(() => {
    let savedTheme = null;
    try {
        savedTheme = localStorage.getItem('covaf.theme');
        document.documentElement.dataset.sidebarCollapsed =
            localStorage.getItem('covaf.sidebarCollapsed') === 'true' ? 'true' : 'false';
    } catch {
        document.documentElement.dataset.sidebarCollapsed = 'false';
    }

    document.documentElement.dataset.theme = savedTheme === 'dark' ? 'dark' : 'light';
})();
