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
        if (!select) return;
        if (select.dataset.virosUpgraded === 'true') {
            select.style.display = 'none';
            return;
        }
        if (select.dataset.native === 'true') return;

        // If next sibling is already a viros-dropdown-container, remove old duplicate container
        if (select.nextElementSibling && select.nextElementSibling.classList.contains('viros-dropdown-container')) {
            select.nextElementSibling.remove();
        }

        select.dataset.virosUpgraded = 'true';

        // Force native select to be completely hidden so it never shows twice
        select.style.display = 'none';

        // Dynamic helper to determine if search bar should be displayed
        function getIsNoSearch() {
            // 1. Explicit search flag (data-search="true" or class="searchable") ALWAYS enables search
            if (select.dataset.search === 'true' || select.classList.contains('searchable')) {
                return false;
            }
            // 2. Explicit no-search flag (data-no-search="true" or class="no-search") disables search
            if (select.dataset.noSearch === 'true' || select.classList.contains('no-search')) {
                return true;
            }
            // 3. Page size selector (entries per page) should not have search
            if (select.id === 'pageSizeSelect' || (select.id && select.id.toLowerCase().includes('pagesize'))) {
                return true;
            }
            // 4. Status / binary toggles (Active / Inactive, Locked / Unlocked, etc.) with <= 3 options disable search
            const idOrName = ((select.id || '') + ' ' + (select.name || '')).toLowerCase();
            const isStatusLike = idOrName.includes('status') || idOrName.includes('lock') || idOrName.includes('mandatory');
            if (isStatusLike && select.options.length <= 3) {
                return true;
            }
            // 5. All master data dropdowns (Customers, Parts, BOM, Processes, Consumables, Bins, Tools, etc.)
            // and general selects are ALWAYS searchable by default!
            return false;
        }

        const isNoSearch = getIsNoSearch();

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
        menu.className = 'viros-dropdown-menu' + (isNoSearch ? ' no-search-menu' : '');

        // Search box inside menu
        const searchWrap = document.createElement('div');
        searchWrap.className = 'viros-dropdown-search-wrap';
        if (isNoSearch) {
            searchWrap.style.display = 'none';
        }

        const searchIcon = document.createElement('span');
        searchIcon.className = 'viros-dropdown-search-icon';
        searchIcon.innerHTML = SEARCH_SVG;

        const searchInput = document.createElement('input');
        searchInput.type = 'text';
        searchInput.className = 'viros-dropdown-search-input';
        searchInput.placeholder = select.dataset.searchPlaceholder || 'Search...';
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

        let highlightedIndex = -1;

        // Build option items from select
        function renderOptions() {
            const noSearch = getIsNoSearch();
            searchWrap.style.display = noSearch ? 'none' : '';
            menu.classList.toggle('no-search-menu', noSearch);
            searchInput.placeholder = select.dataset.searchPlaceholder || 'Search...';

            optionsList.innerHTML = '';
            const options = Array.from(select.options);
            let selectedHtml = '';
            let selectedText = '';

            options.forEach((opt, index) => {
                const li = document.createElement('li');
                li.className = 'viros-dropdown-option';
                li.dataset.value = opt.value;
                li.dataset.index = index;

                const textSpan = document.createElement('span');
                textSpan.className = 'viros-dropdown-option-label';

                const valLower = (opt.value || '').toLowerCase();
                let dotHtml = '';
                if (valLower === 'active') {
                    dotHtml = '<span class="viros-status-dot dot-active"></span>';
                } else if (valLower === 'inactive') {
                    dotHtml = '<span class="viros-status-dot dot-inactive"></span>';
                }

                textSpan.innerHTML = dotHtml + (opt.textContent || '');

                const checkSpan = document.createElement('span');
                checkSpan.className = 'viros-dropdown-option-check';
                checkSpan.innerHTML = CHECK_SVG;

                li.appendChild(textSpan);
                li.appendChild(checkSpan);

                if (opt.selected) {
                    li.classList.add('selected');
                    selectedHtml = textSpan.innerHTML;
                    selectedText = opt.textContent;
                }

                li.addEventListener('click', function (e) {
                    e.stopPropagation();
                    selectOption(opt.value);
                });

                optionsList.appendChild(li);
            });

            if (selectedHtml) {
                triggerText.innerHTML = selectedHtml;
            } else {
                triggerText.textContent = selectedText || (options[0] ? options[0].textContent : 'Select...');
            }
        }

        function selectOption(value) {
            if (select.value !== value) {
                select.value = value;
                select.dispatchEvent(new Event('change', { bubbles: true }));
            }
            updateSelectionState();
            closeDropdown();
        }

        function updateSelectionState() {
            const currentVal = select.value;
            const items = optionsList.querySelectorAll('.viros-dropdown-option');
            let foundHtml = '';

            items.forEach(item => {
                const isSelected = item.dataset.value === currentVal;
                item.classList.toggle('selected', isSelected);
                if (isSelected) {
                    foundHtml = item.querySelector('.viros-dropdown-option-label').innerHTML;
                }
            });

            if (foundHtml) {
                triggerText.innerHTML = foundHtml;
            } else if (select.options[select.selectedIndex]) {
                const opt = select.options[select.selectedIndex];
                const valLower = (opt.value || '').toLowerCase();
                let dot = '';
                if (valLower === 'active') dot = '<span class="viros-status-dot dot-active"></span>';
                else if (valLower === 'inactive') dot = '<span class="viros-status-dot dot-inactive"></span>';
                triggerText.innerHTML = dot + opt.textContent;
            } else if (select.options[0]) {
                triggerText.textContent = select.options[0].textContent;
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
            if (spaceBelow < 220 && rect.top > 220) {
                container.classList.add('dropup');
            } else {
                container.classList.remove('dropup');
            }

            // Horizontal alignment check (open towards left if near boundary)
            const drawer = container.closest('.cust-drawer') || container.closest('.cust-page-container');
            const boundaryRight = drawer ? drawer.getBoundingClientRect().right : window.innerWidth;
            if ((boundaryRight - rect.left < 210) || (rect.right > boundaryRight - 40)) {
                container.classList.add('align-right');
            } else {
                container.classList.remove('align-right');
            }

            container.classList.add('open');
            trigger.setAttribute('aria-expanded', 'true');
            searchInput.value = '';
            filterList('');

            // Focus search input only if search box is visible
            if (!getIsNoSearch()) {
                setTimeout(() => searchInput.focus(), 50);
            }
        }

        function closeDropdown() {
            container.classList.remove('open');
            trigger.setAttribute('aria-expanded', 'false');
            searchInput.value = '';
            filterList('');
            clearHighlight();
        }

        function getVisibleItems() {
            return Array.from(optionsList.querySelectorAll('.viros-dropdown-option'))
                .filter(el => el.style.display !== 'none');
        }

        function clearHighlight() {
            highlightedIndex = -1;
            optionsList.querySelectorAll('.viros-dropdown-option.highlighted').forEach(el => {
                el.classList.remove('highlighted');
            });
        }

        function setHighlight(index) {
            const visible = getVisibleItems();
            if (visible.length === 0) {
                highlightedIndex = -1;
                return;
            }
            if (index < 0) index = 0;
            if (index >= visible.length) index = visible.length - 1;

            clearHighlight();
            highlightedIndex = index;
            const target = visible[index];
            if (target) {
                target.classList.add('highlighted');
                target.scrollIntoView({ block: 'nearest' });
            }
        }

        function filterList(query) {
            const lowerQuery = query.toLowerCase().trim();
            const items = optionsList.querySelectorAll('.viros-dropdown-option');
            let matchCount = 0;

            items.forEach(item => {
                const label = (item.querySelector('.viros-dropdown-option-label')?.textContent || '').toLowerCase();
                const val = (item.dataset.value || '').toLowerCase();
                const matches = !lowerQuery || label.includes(lowerQuery) || val.includes(lowerQuery);
                item.style.display = matches ? 'flex' : 'none';
                if (matches) matchCount++;
            });

            emptyState.classList.toggle('visible', matchCount === 0);
            clearHighlight();
            if (lowerQuery && matchCount > 0) {
                setHighlight(0);
            }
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
            const visible = getVisibleItems();
            if (e.key === 'Escape') {
                e.preventDefault();
                closeDropdown();
                trigger.focus();
            } else if (e.key === 'ArrowDown') {
                e.preventDefault();
                setHighlight(highlightedIndex + 1);
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                setHighlight(highlightedIndex - 1);
            } else if (e.key === 'Enter') {
                e.preventDefault();
                if (visible.length > 0) {
                    const chosen = (highlightedIndex >= 0 && visible[highlightedIndex]) ? visible[highlightedIndex] : visible[0];
                    if (chosen) {
                        selectOption(chosen.dataset.value);
                    }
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

    // Global document click listener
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

    // Auto sync on form reset
    document.addEventListener('reset', function (e) {
        if (e.target && (e.target.tagName === 'FORM' || e.target.classList.contains('cust-form-simple-body'))) {
            setTimeout(() => {
                const formSelects = e.target.querySelectorAll('select[data-viros-upgraded="true"]');
                formSelects.forEach(sel => {
                    if (sel._virosDropdown) sel._virosDropdown.update();
                });
            }, 30);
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

    // Auto-detect and upgrade any dynamically created <select> elements in the DOM
    if (typeof MutationObserver !== 'undefined') {
        const observer = new MutationObserver(mutations => {
            mutations.forEach(m => {
                if (m.addedNodes && m.addedNodes.length > 0) {
                    m.addedNodes.forEach(node => {
                        if (node.nodeType === 1) {
                            if (node.classList && (node.classList.contains('viros-dropdown-container') || node.classList.contains('viros-dropdown-menu'))) {
                                return;
                            }
                            if (node.tagName === 'SELECT') {
                                upgradeSelect(node);
                            } else if (node.querySelectorAll) {
                                const newSelects = node.querySelectorAll('select:not([data-viros-upgraded="true"])');
                                newSelects.forEach(upgradeSelect);
                            }
                        }
                    });
                }
            });
        });
        observer.observe(document.documentElement, { childList: true, subtree: true });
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
        },
        sync: function (formOrContainer) {
            const root = typeof formOrContainer === 'string' ? document.querySelector(formOrContainer) : (formOrContainer || document);
            if (!root) return;
            const selects = root.querySelectorAll('select[data-viros-upgraded="true"]');
            selects.forEach(sel => {
                if (sel._virosDropdown) sel._virosDropdown.update();
            });
        }
    };
})();
