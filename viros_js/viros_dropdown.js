/**
 * iEMS - Global Searchable Dropdown Engine
 * File: viros_js/viros_dropdown.js
 * Transforms standard HTML <select> elements into searchable dropdowns globally
 */

(function () {
    const CHECK_SVG = `
        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="20 6 9 17 4 12"></polyline>
        </svg>`;

    const CARET_SVG = `
        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <polyline points="6 9 12 15 18 9"></polyline>
        </svg>`;

    const SEARCH_SVG = `
        <svg width="10" height="10" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <circle cx="11" cy="11" r="8"></circle>
            <line x1="21" y1="21" x2="16.65" y2="16.65"></line>
        </svg>`;

    function upgradeSelect(select) {
        if (!select || select.dataset.virosUpgraded === 'true') return;
        if (select.classList.contains('no-search') || select.dataset.noSearch === 'true') return;

        select.dataset.virosUpgraded = 'true';

        // Hide native select visually but keep in DOM for forms/events
        select.style.display = 'none';

        // Create container wrapper
        const container = document.createElement('div');
        container.className = 'viros-dropdown-container';

        // Copy layout classes if any
        if (select.className) {
            select.className.split(' ').forEach(cls => {
                if (cls && !cls.includes('cust-filter-select') && !cls.includes('cust-form-select')) {
                    container.classList.add(cls + '-dropdown');
                }
            });
        }

        // Trigger button
        const trigger = document.createElement('div');
        trigger.className = 'viros-dropdown-trigger';
        trigger.setAttribute('tabindex', '0');
        trigger.setAttribute('role', 'combobox');
        trigger.setAttribute('aria-expanded', 'false');

        const triggerText = document.createElement('span');
        triggerText.className = 'viros-dropdown-text';

        const arrowSpan = document.createElement('span');
        arrowSpan.className = 'viros-dropdown-arrow';
        arrowSpan.innerHTML = CARET_SVG;

        trigger.appendChild(triggerText);
        trigger.appendChild(arrowSpan);

        // Floating menu
        const menu = document.createElement('div');
        menu.className = 'viros-dropdown-menu';

        // Search box inside menu
        const searchWrap = document.createElement('div');
        searchWrap.className = 'viros-dropdown-search-wrap';

        const searchIcon = document.createElement('span');
        searchIcon.className = 'viros-dropdown-search-icon';
        searchIcon.innerHTML = SEARCH_SVG;

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'viros-dropdown-search-input';
        searchInput.placeholder = 'Search...';
        searchInput.autocomplete = 'off';

        searchWrap.appendChild(searchIcon);
        searchWrap.appendChild(searchInput);

        // Options list
        const optionsList = document.createElement('ul');
        optionsList.className = 'viros-dropdown-options-list';

        // Empty result state
        const emptyState = document.createElement('div');
        emptyState.className = 'viros-dropdown-empty';
        emptyState.textContent = 'No matching options';

        menu.appendChild(searchWrap);
        menu.appendChild(optionsList);
        menu.appendChild(emptyState);

        container.appendChild(trigger);
        container.appendChild(menu);

        // Insert container right after native select
        select.parentNode.insertBefore(container, select.nextSibling);

        // Build option items from select
        function renderOptions() {
            optionsList.innerHTML = '';
            const options = Array.from(select.options);
            let selectedText = '';

            options.forEach((opt, index) => {
                const li = document.createElement('li');
                li.className = 'viros-dropdown-option';
                li.dataset.value = opt.value;
                li.dataset.index = index;

                const textSpan = document.createElement('span');
                textSpan.className = 'viros-dropdown-option-label';
                textSpan.textContent = opt.textContent;

                const checkSpan = document.createElement('span');
                checkSpan.className = 'viros-dropdown-option-check';
                checkSpan.innerHTML = CHECK_SVG;

                li.appendChild(textSpan);
                li.appendChild(checkSpan);

                if (opt.selected) {
                    li.classList.add('selected');
                    selectedText = opt.textContent;
                }

                li.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectOption(opt.value);
                });

                optionsList.appendChild(li);
            });

            triggerText.textContent = selectedText || (options[0] ? options[0].textContent : 'Select...');
        }

        function selectOption(value) {
            if (select.value !== value) {
                select.value = value;
                // Dispatch native event
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            updateSelectionState();
            closeDropdown();
        }

        function updateSelectionState() {
            const currentVal = select.value;
            const items = optionsList.querySelectorAll('.viros-dropdown-option');
            let foundText = '';

            items.forEach(item => {
                const isSelected = item.dataset.value === currentVal;
                item.classList.toggle('selected', isSelected);
                if (isSelected) {
                    foundText = item.querySelector('.viros-dropdown-option-label').textContent;
                }
            });

            if (foundText) {
                triggerText.textContent = foundText;
            } else if (select.options[select.selectedIndex]) {
                triggerText.textContent = select.options[select.selectedIndex].textContent;
            }
        }

        function openDropdown() {
            // Close other open dropdowns first
            document.querySelectorAll('.viros-dropdown-container.open').forEach(dd => {
                if (dd !== container) dd.classList.remove('open');
            });

            // Viewport collision check (open up or down)
            const rect = trigger.getBoundingClientRect();
            const spaceBelow = window.innerHeight - rect.bottom;
            if (spaceBelow < 210 && rect.top > 210) {
                container.classList.add('dropup');
            } else {
                container.classList.remove('dropup');
            }

            container.classList.add('open');
            trigger.setAttribute('aria-expanded', 'true');
            searchInput.value = '';
            filterList('');

            // Focus search input
            setTimeout(() => searchInput.focus(), 50);
        }

        function closeDropdown() {
            container.classList.remove('open');
            trigger.setAttribute('aria-expanded', 'false');
            searchInput.value = '';
            filterList('');
        }

        function filterList(query) {
            const lowerQuery = query.toLowerCase().trim();
            const items = optionsList.querySelectorAll('.viros-dropdown-option');
            let matchCount = 0;

            items.forEach(item => {
                const label = (item.querySelector('.viros-dropdown-option-label')?.textContent || '').toLowerCase();
                const matches = !lowerQuery || label.includes(lowerQuery);
                item.style.display = matches ? 'flex' : 'none';
                if (matches) matchCount++;
            });

            emptyState.classList.toggle('visible', matchCount === 0);
        }

        // Event Listeners
        trigger.addEventListener('click', function (e) {
            e.stopPropagation();
            if (container.classList.contains('open')) {
                closeDropdown();
            } else {
                openDropdown();
            }
        });

        trigger.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' || e.key === ' ' || e.key === 'ArrowDown') {
                e.preventDefault();
                openDropdown();
            }
        });

        searchInput.addEventListener('input', function () {
            filterList(this.value);
        });

        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Escape') {
                closeDropdown();
                trigger.focus();
            } else if (e.key === 'Enter') {
                e.preventDefault();
                // Select first visible option
                const firstVisible = Array.from(optionsList.querySelectorAll('.viros-dropdown-option'))
                    .find(el => el.style.display !== 'none');
                if (firstVisible) {
                    selectOption(firstVisible.dataset.value);
                }
            }
        });

        // Listen on native select change (if updated programmatically)
        select.addEventListener('change', updateSelectionState);

        // Initial render
        renderOptions();

        // Expose instance methods on native element
        select._virosDropdown = {
            refresh: renderOptions,
            update: updateSelectionState,
            container: container
        };
    }

    // Global document listeners
    document.addEventListener('click', function (e) {
        if (!e.target.closest('.viros-dropdown-container')) {
            document.querySelectorAll('.viros-dropdown-container.open').forEach(dd => {
                dd.classList.remove('open');
            });
        }
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.viros-dropdown-container.open').forEach(dd => {
                dd.classList.remove('open');
            });
        }
    });

    // Auto initialize on DOM ready
    function initAll(root = document) {
        const selects = root.querySelectorAll('select:not([data-viros-upgraded="true"])');
        selects.forEach(upgradeSelect);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => initAll());
    } else {
        initAll();
    }

    // Expose Global API
    window.VirosDropdown = {
        init: initAll,
        upgrade: upgradeSelect,
        refresh: function (select) {
            if (select && select._virosDropdown) {
                select._virosDropdown.refresh();
            } else if (typeof select === 'string') {
                const el = document.querySelector(select);
                if (el && el._virosDropdown) el._virosDropdown.refresh();
            }
        }
    };
})();
