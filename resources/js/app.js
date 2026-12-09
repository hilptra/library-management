import './bootstrap';

import Alpine from 'alpinejs';

window.Alpine = Alpine;

window.toggleTheme = function () {
    const isDark = document.documentElement.classList.toggle('dark');
    localStorage.setItem('theme', isDark ? 'dark' : 'light');
    window.dispatchEvent(new CustomEvent('theme-changed', { detail: { dark: isDark } }));
};

Alpine.start();