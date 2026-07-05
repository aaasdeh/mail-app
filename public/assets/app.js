document.addEventListener('click', (event) => {
  const target = event.target.closest('[data-confirm]');
  if (!target) {
    return;
  }

  const message = target.getAttribute('data-confirm') || '确认执行此操作？';
  if (!window.confirm(message)) {
    event.preventDefault();
  }
});

document.addEventListener('click', async (event) => {
  const trigger = event.target.closest('[data-copy-trigger]');
  if (!trigger) {
    return;
  }

  const row = trigger.closest('[data-copy-row]');
  const source = row?.querySelector('[data-copy-text]');
  const text = source?.textContent?.trim() || '';
  if (!text) {
    return;
  }

  try {
    await navigator.clipboard.writeText(text);
    const oldText = trigger.textContent;
    trigger.textContent = '已复制';
    window.setTimeout(() => {
      trigger.textContent = oldText;
    }, 1200);
  } catch (error) {
    window.alert('复制失败，可以手动选中文本复制。');
  }
});

(() => {
  const shell = document.querySelector('[data-shell]');
  if (!shell) {
    return;
  }

  const themeMenu = document.querySelector('[data-theme-menu]');
  const themeToggle = document.querySelector('[data-theme-toggle]');
  const themePopover = document.querySelector('[data-theme-popover]');
  const themeOptions = Array.from(document.querySelectorAll('[data-theme-option]'));
  const themes = ['auto', 'white', 'light', 'dark'];

  const applyTheme = (theme) => {
    const nextTheme = themes.includes(theme) ? theme : 'light';
    document.documentElement.dataset.theme = nextTheme;
    window.localStorage.setItem('mail_app_theme', nextTheme);

    themeOptions.forEach((option) => {
      const active = option.dataset.themeOption === nextTheme;
      option.classList.toggle('active', active);
      option.setAttribute('aria-checked', active ? 'true' : 'false');
    });
  };

  const closeThemeMenu = () => {
    if (!themePopover || !themeToggle) {
      return;
    }

    themePopover.hidden = true;
    themeMenu?.classList.remove('open');
    themeToggle.setAttribute('aria-expanded', 'false');
  };

  const openThemeMenu = () => {
    if (!themePopover || !themeToggle) {
      return;
    }

    themePopover.hidden = false;
    themeMenu?.classList.add('open');
    themeToggle.setAttribute('aria-expanded', 'true');
  };

  applyTheme(window.localStorage.getItem('mail_app_theme') || 'light');

  document.querySelector('[data-sidebar-collapse]')?.addEventListener('click', () => {
    shell.classList.toggle('sidebar-is-collapsed');
  });

  document.querySelector('[data-mobile-menu]')?.addEventListener('click', () => {
    shell.classList.toggle('sidebar-open');
  });

  document.querySelector('[data-sidebar-close]')?.addEventListener('click', () => {
    shell.classList.remove('sidebar-open');
  });

  themeToggle?.addEventListener('click', (event) => {
    event.stopPropagation();
    if (themePopover?.hidden) {
      openThemeMenu();
      return;
    }
    closeThemeMenu();
  });

  themeOptions.forEach((option) => {
    option.addEventListener('click', () => {
      applyTheme(option.dataset.themeOption);
      closeThemeMenu();
    });
  });

  document.addEventListener('click', (event) => {
    if (!themeMenu?.contains(event.target)) {
      closeThemeMenu();
    }
  });

  document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') {
      closeThemeMenu();
    }
  });
})();
