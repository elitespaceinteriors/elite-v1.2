// A menu group remembers whether the user left it open. The group holding the current page always starts open.
document.addEventListener('alpine:init', () => {
    window.Alpine.data('navGroup', (name, openByDefault) => ({
        expanded: openByDefault,
        storageKey: '',
        init() {
            const userId = document.getElementById('main-content')?.dataset.tableUserId || 'guest';
            this.storageKey = `elite.sidebar.group.${userId}.${name}`;
            const stored = localStorage.getItem(this.storageKey);
            if (this.$el.querySelector('.is-active')) this.expanded = true;
            else if (stored !== null) this.expanded = stored === 'true';
        },
        setExpanded(value) {
            this.expanded = value;
            localStorage.setItem(this.storageKey, String(value));
        },
    }));
});
