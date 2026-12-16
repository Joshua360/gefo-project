/* Scripted AI-example selector. No network requests, prompts or backend writes. */
(() => {
  'use strict';
  function activate(root, next, focus) {
    const tabs = [...root.querySelectorAll('[data-exp-ai-question]')];
    const panels = [...root.querySelectorAll('[data-exp-ai-answer]')];
    const id = next.getAttribute('data-exp-ai-question');
    for (const tab of tabs) {
      const active = tab === next;
      tab.setAttribute('aria-selected', active ? 'true' : 'false');
      tab.tabIndex = active ? 0 : -1;
    }
    for (const panel of panels) panel.hidden = panel.getAttribute('data-exp-ai-answer') !== id;
    if (focus) next.focus();
  }
  document.querySelectorAll('[data-exp-ai]').forEach((root) => {
    const tabs = [...root.querySelectorAll('[data-exp-ai-question]')];
    tabs.forEach((tab, i) => {
      tab.addEventListener('click', () => activate(root, tab, false));
      tab.addEventListener('keydown', (event) => {
        if (!['ArrowDown', 'ArrowUp', 'Home', 'End'].includes(event.key)) return;
        event.preventDefault();
        let nextIndex = i;
        if (event.key === 'ArrowDown') nextIndex = (i + 1) % tabs.length;
        if (event.key === 'ArrowUp') nextIndex = (i - 1 + tabs.length) % tabs.length;
        if (event.key === 'Home') nextIndex = 0;
        if (event.key === 'End') nextIndex = tabs.length - 1;
        activate(root, tabs[nextIndex], true);
      });
    });
  });
})();
