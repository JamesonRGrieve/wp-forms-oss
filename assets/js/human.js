// SPDX-License-Identifier: AGPL-3.0-or-later
"use strict";
(() => {
  // src/admin/human.ts
  var patience = 15e3;
  var loading;
  async function load() {
    loading ??= new Promise((resolve) => {
      const script = document.createElement("script");
      const done = () => {
        resolve();
      };
      script.src = "https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit";
      script.addEventListener("load", done);
      script.addEventListener("error", done);
      document.head.append(script);
    });
    return loading;
  }
  async function pass(box) {
    await load();
    return new Promise((resolve) => {
      if (window.turnstile === void 0) {
        resolve();
      }
      window.turnstile?.render(box, { sitekey: box.dataset.formbuilderHuman ?? "", callback: resolve });
    });
  }
  async function late() {
    return new Promise((resolve) => {
      setTimeout(resolve, patience);
    });
  }
  function guard(box) {
    const form = box.closest("form");
    let checking;
    let ready = false;
    let waiting = false;
    const check = async () => {
      checking ??= pass(box);
      await checking;
      ready = true;
    };
    const start = () => {
      void check();
    };
    form?.addEventListener("focusin", start);
    form?.addEventListener("pointerdown", start);
    form?.addEventListener("submit", (event) => {
      if (ready) {
        return;
      }
      event.preventDefault();
      if (waiting) {
        return;
      }
      waiting = true;
      const { submitter } = event;
      const send = async () => {
        await Promise.race([check(), late()]);
        ready = true;
        form.requestSubmit(submitter);
      };
      void send();
    });
  }
  document.querySelectorAll("[data-formbuilder-human]").forEach(guard);
})();
