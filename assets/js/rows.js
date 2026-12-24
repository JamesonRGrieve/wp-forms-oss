// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/admin/rows.ts
  function extend(table) {
    const button = document.createElement("button");
    button.type = "button";
    button.textContent = table.dataset.formbuilderRows ?? "";
    button.addEventListener("click", () => {
      const row = table.tBodies[0]?.lastElementChild;
      if (!(row instanceof HTMLElement)) {
        return;
      }
      const copy = document.createElement("tr");
      copy.innerHTML = row.innerHTML;
      for (const input of copy.querySelectorAll("input")) {
        input.value = "";
      }
      row.after(copy);
      copy.querySelector("input")?.focus();
    });
    table.after(button);
  }
  document.querySelectorAll("table[data-formbuilder-rows]").forEach(extend);
})();
