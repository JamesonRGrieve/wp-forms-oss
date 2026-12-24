// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/calculation/formula.ts
  var deepest = 50;
  function result(formula, value) {
    const tokens = read(formula.trimEnd());
    const reader = new Reader(tokens, value);
    const total = reader.sum();
    return reader.finished() && Number.isFinite(total) ? total : NaN;
  }
  function read(formula) {
    const pattern = /\s*(?:(\d+(?:\.\d+)?)|\{(?:[^{}]*:)?(\d+(?:\.\d+)?)(?::([a-z]+))?\}|([-+*/()]))/y;
    const tokens = [];
    while (pattern.lastIndex < formula.length) {
      const found = pattern.exec(formula);
      if (found === null) {
        return [];
      }
      const [, digits, field, part = "", sign = ""] = found;
      if (digits !== void 0) {
        tokens.push({ kind: "number", text: digits, part: "" });
      } else if (field !== void 0) {
        tokens.push({ kind: "field", text: field, part });
      } else {
        tokens.push({ kind: "sign", text: sign, part: "" });
      }
    }
    return tokens;
  }
  var Reader = class {
    constructor(tokens, value) {
      this.tokens = tokens;
      this.value = value;
    }
    tokens;
    value;
    at = 0;
    depth = 0;
    finished() {
      return this.at === this.tokens.length;
    }
    sum() {
      let total = this.product();
      for (let sign = this.take("+-"); sign !== ""; sign = this.take("+-")) {
        const next = this.product();
        total += sign === "+" ? next : -next;
      }
      return total;
    }
    product() {
      let total = this.single();
      for (let sign = this.take("*/"); sign !== ""; sign = this.take("*/")) {
        const next = this.single();
        total = sign === "*" ? total * next : next === 0 ? NaN : total / next;
      }
      return total;
    }
    single() {
      const sign = this.take("-(");
      if (sign !== "") {
        this.depth += 1;
        if (this.depth > deepest) {
          return NaN;
        }
        const inside = sign === "-" ? -this.single() : this.sum();
        this.depth -= 1;
        return sign === "(" && this.take(")") === "" ? NaN : inside;
      }
      const token = this.tokens[this.at];
      this.at += 1;
      if (token === void 0 || token.kind === "sign") {
        return NaN;
      }
      return token.kind === "number" ? Number(token.text) : this.value(token.text, token.part);
    }
    take(signs) {
      const token = this.tokens[this.at];
      if (token?.kind !== "sign" || !signs.includes(token.text)) {
        return "";
      }
      this.at += 1;
      return token.text;
    }
  };

  // src/calculation/answers.ts
  var amount = /^[+-]?(?:\d+(?:\.\d*)?|\.\d+)(?:e[+-]?\d+)?$/i;
  function compares(operator, answer, value) {
    const numbers = amount.test(answer) && amount.test(value);
    switch (operator) {
      case "is":
        return numbers ? Number(answer) === Number(value) : answer === value;
      case ">":
        return numbers && Number(answer) > Number(value);
      case "<":
        return numbers && Number(answer) < Number(value);
      case "contains":
        return value !== "" && answer.includes(value);
      case "starts_with":
        return value !== "" && answer.startsWith(value);
      default:
        return value !== "" && answer.endsWith(value);
    }
  }
  function holds({ operator, value }, answers) {
    const given = answers.length === 0 ? [""] : answers;
    const wanted = value.trim().toLowerCase();
    const any = (how) => given.some((answer) => compares(how, answer.trim().toLowerCase(), wanted));
    return operator === "isnot" ? !any("is") : any(operator);
  }
  function add(numbers) {
    return numbers.reduce((total, next) => total + next, 0);
  }
  var Answers = class {
    constructor(fields, given, decimals) {
      this.fields = fields;
      this.given = given;
      this.decimals = decimals;
    }
    fields;
    given;
    decimals;
    known = /* @__PURE__ */ new Map();
    busy = /* @__PURE__ */ new Set();
    shows(id) {
      const field = this.field(id);
      if (field === void 0) {
        return false;
      }
      const known = this.known.get(id);
      if (known !== void 0) {
        return known;
      }
      this.known.set(id, true);
      const shown = this.meets(field) && this.around(field).every((outer) => this.shows(outer.id));
      this.known.set(id, shown);
      return shown;
    }
    /** In the smallest unit of the currency; NaN when it can't be worked out. */
    total() {
      const products = this.fields.filter(
        (field) => field.type === "product" && this.shows(field.id) && this.wanted(field)
      );
      const lines = products.map((field) => {
        const quantity = this.quantity(field.id);
        return quantity > 0 ? this.smallest(this.amount(this.price(field)) * quantity) : 0;
      });
      return Math.max(0, add(lines));
    }
    /** The result of a calculated field; NaN when it can't be worked out. */
    calculated(id) {
      const field = this.field(id);
      if (field === void 0 || this.busy.has(id)) {
        return NaN;
      }
      this.busy.add(id);
      const found = result(field.formula, (other, part) => this.value(Math.trunc(Number(other)), part));
      this.busy.delete(id);
      return found;
    }
    amount(units) {
      return units / 10 ** this.decimals;
    }
    field(id) {
      return this.fields.find((field) => field.id === id);
    }
    answers(id) {
      if (!this.shows(id)) {
        return [];
      }
      const field = this.field(id);
      if (field === void 0 || field.formula === "") {
        const given = this.given(id);
        return field?.other === true ? given.filter((answer) => answer.trim() !== "").slice(0, 1) : given;
      }
      const found = this.calculated(id);
      return Number.isNaN(found) ? [] : [String(Number(found.toFixed(6)))];
    }
    meets({ conditions: { rules, all, hides } }) {
      const held = (rule) => holds(rule, this.answers(rule.field));
      return rules.length === 0 || (all ? rules.every(held) : rules.some(held)) !== hides;
    }
    /** The page and the section it stands in. */
    around(field) {
      const before = this.fields.slice(0, this.fields.indexOf(field));
      const types = before.map(({ type }) => type);
      const page = field.type === "page" ? -1 : types.lastIndexOf("page");
      const section = field.type === "page" || field.type === "section" ? -1 : types.lastIndexOf("section");
      return before.filter((outer) => outer === before[page] || section > page && outer === before[section]);
    }
    wanted(field) {
      return field.formula !== "" || field.choices.length === 0 && !field.ownPrice || this.answers(field.id).length > 0;
    }
    quantity(product) {
      const asked = this.fields.filter(
        (field) => field.type === "quantity" && field.product === product && this.shows(field.id)
      );
      return asked.length === 0 ? 1 : Math.max(0, add(asked.map(({ id }) => this.number(id))));
    }
    price(product) {
      const options = this.fields.filter((field) => field.product === product.id && field.type !== "quantity");
      return this.ownPrice(product) + add(options.map((option) => this.cost(option)));
    }
    ownPrice(product) {
      if (product.formula !== "") {
        return this.smallest(this.calculated(product.id));
      }
      if (product.choices.length > 0) {
        return this.cost(product);
      }
      return product.ownPrice ? this.smallest(this.number(product.id)) : product.price;
    }
    cost(field) {
      const answers = this.answers(field.id).map((answer) => answer.trim());
      return add(field.choices.filter(({ value }) => answers.includes(value.trim())).map(({ price }) => price));
    }
    number(id) {
      const answer = this.answers(id)[0]?.trim() ?? "";
      return amount.test(answer) ? Number(answer) : 0;
    }
    smallest(sum) {
      const units = Math.sign(sum) * Math.round(Math.abs(sum) * 10 ** this.decimals);
      return Math.abs(units) < 2 ** 53 ? units : NaN;
    }
    value(id, part) {
      const field = this.field(id);
      if (field === void 0 || !this.shows(id)) {
        return 0;
      }
      if (part === "qty") {
        return this.quantity(id);
      }
      if (part === "value") {
        return this.number(id);
      }
      if (field.type === "product") {
        return this.amount(this.price(field));
      }
      if (field.formula !== "") {
        return this.calculated(id);
      }
      return field.choices.length > 0 && (part === "price" || field.product > 0) ? this.amount(this.cost(field)) : this.number(id);
    }
  };

  // src/admin/forms.ts
  function follow(form) {
    const { fields, currency, decimals } = JSON.parse(form.dataset.formbuilder ?? "");
    const update = () => {
      const filled = new FormData(form);
      const given = (id) => ["formbuilder", "formbuilder_files"].flatMap((name) => filled.getAll(`${name}[${String(id)}][]`)).map((answer) => typeof answer === "string" ? answer : answer.name);
      const answers = new Answers(fields, given, decimals);
      for (const box of form.querySelectorAll("[data-formbuilder-field]")) {
        box.hidden = !answers.shows(Number(box.dataset.formbuilderField));
      }
      for (const output of form.querySelectorAll("[data-formbuilder-result]")) {
        const { formbuilderResult: wanted } = output.dataset;
        const [amount2, digits, unit] = wanted === "total" ? [answers.amount(answers.total()), decimals, ` ${currency}`] : [answers.calculated(Number(wanted)), 0, ""];
        const written = new Intl.NumberFormat(void 0, {
          minimumFractionDigits: digits,
          maximumFractionDigits: Math.max(digits, 6)
        });
        output.textContent = `${Number.isNaN(amount2) ? "—" : written.format(amount2)}${unit}`;
        output.closest("p")?.removeAttribute("hidden");
      }
    };
    form.addEventListener("input", update);
    window.addEventListener("pageshow", update);
    update();
  }
  document.querySelectorAll("form[data-formbuilder]").forEach(follow);
})();
