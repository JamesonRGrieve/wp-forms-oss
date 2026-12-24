// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/admin/steps.ts
  function split(form) {
    const steps = [];
    for (const box of form.querySelectorAll("[data-formbuilder-field]")) {
      const step = steps.at(-1);
      if (step === void 0 || box.dataset.formbuilderPage !== void 0) {
        steps.push([box]);
      } else {
        step.push(box);
      }
    }
    return steps;
  }
  function button(text, press) {
    const made = document.createElement("button");
    made.type = "button";
    made.className = "wp-element-button";
    made.textContent = text;
    made.addEventListener("click", press);
    return made;
  }
  function shown(step) {
    return step.some((box) => !box.hidden);
  }
  function controls(step) {
    return step.filter((box) => !box.hidden).flatMap((box) => [...box.querySelectorAll("input, select, textarea")]);
  }
  function walk(form) {
    const words = JSON.parse(form.dataset.formbuilderSteps ?? "");
    const steps = split(form);
    const send = form.querySelector('button[type="submit"]');
    const wrong = steps.findIndex((step) => step.some((box) => box.querySelector("[aria-invalid]") !== null));
    let at = Math.max(0, wrong === -1 ? steps.findIndex(shown) : wrong);
    const beside = (way) => {
      let found = at + way;
      while (steps[found] !== void 0 && !shown(steps[found] ?? [])) {
        found += way;
      }
      return found;
    };
    const place = document.createElement("p");
    place.setAttribute("role", "status");
    const show = () => {
      steps.forEach((step, index) => {
        for (const box of step) {
          box.style.display = index === at ? "" : "none";
        }
      });
      const open = steps.filter(shown);
      const number = open.indexOf(steps[at] ?? []) + 1;
      place.textContent = words.place.replace("%1$d", String(number)).replace("%2$d", String(open.length));
      const last = steps[beside(1)] === void 0;
      back.hidden = steps[beside(-1)] === void 0;
      next.hidden = last;
      if (send !== null) {
        send.hidden = !last;
      }
    };
    const go = (way) => {
      if (way === 1 && !controls(steps[at] ?? []).every((control) => control.reportValidity())) {
        return;
      }
      at = beside(way);
      show();
      controls(steps[at] ?? [])[0]?.focus();
    };
    const back = button(words.back, () => {
      go(-1);
    });
    const next = button(words.next, () => {
      go(1);
    });
    form.prepend(place);
    send?.before(back, " ", next, " ");
    form.addEventListener("input", show);
    form.addEventListener(
      "submit",
      (event) => {
        const later = event.submitter?.hasAttribute("data-formbuilder-later") ?? false;
        if (!later && steps[beside(1)] !== void 0) {
          event.preventDefault();
          event.stopImmediatePropagation();
          go(1);
        }
      },
      { capture: true }
    );
    show();
  }
  document.querySelectorAll("form[data-formbuilder-steps]").forEach(walk);
})();
