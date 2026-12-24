// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/admin/other.ts
  document.querySelectorAll("input[data-formbuilder-other]").forEach((own) => {
    own.addEventListener("input", () => {
      const other = document.getElementById(own.dataset.formbuilderOther ?? "");
      if (other instanceof HTMLInputElement && own.value !== "") {
        other.checked = true;
      }
    });
  });
})();
