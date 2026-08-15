document.addEventListener('DOMContentLoaded', function() {
    const filterToggleBtn = document.getElementById('filterToggleBtn');
    const filterCloseBtn = document.getElementById('filterCloseBtn');
    const filterSidebar = document.getElementById('filterSidebar');
    const filterOverlay = document.getElementById('filterOverlay');
    const filterBadge = document.getElementById('filterBadge');
    
    if (!filterToggleBtn || !filterSidebar || !filterOverlay) {
        return;
    }

    function checkActiveFilters() {
        const urlParams = new URLSearchParams(window.location.search);
        const filterParams = ['genre', 'artist', 'rating', 'username', 'dateFrom', 'dateTo', 'album', 'track'];
        
        for (const param of filterParams) {
            const value = urlParams.get(param);
            if (value && value !== '0' && value !== '') {
                if (filterBadge) {
                    filterBadge.style.display = 'block';
                }
                return true;
            }
        }
        
        const sort = urlParams.get('sort');
        if (sort && sort !== 'newest') {
            if (filterBadge) {
                filterBadge.style.display = 'block';
            }
            return true;
        }
        
        if (filterBadge) {
            filterBadge.style.display = 'none';
        }
        return false;
    }

    function getFirstFocusable(container) {
        if (!container) return null;
        return container.querySelector(
            'a[href]:not([disabled]), button:not([disabled]), textarea:not([disabled]), input:not([disabled]), select:not([disabled]), [tabindex]:not([tabindex="-1"])'
        );
    }

    function openSidebar() {
        filterSidebar.classList.add('active');
        filterOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
        const first = getFirstFocusable(filterSidebar);
        if (first) {
            first.focus();
        }
    }

    function closeSidebar() {
        filterSidebar.classList.remove('active');
        filterOverlay.classList.remove('active');
        document.body.style.overflow = '';
        if (filterToggleBtn) {
            filterToggleBtn.focus();
        }
    }

    if (filterToggleBtn) {
        filterToggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            openSidebar();
        });
    }

    if (filterCloseBtn) {
        filterCloseBtn.addEventListener('click', function(e) {
            e.preventDefault();
            closeSidebar();
        });
    }

    if (filterOverlay) {
        filterOverlay.addEventListener('click', function() {
            closeSidebar();
        });
    }

    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && filterSidebar.classList.contains('active')) {
            closeSidebar();
        }
    });

    checkActiveFilters();

    const searchInput = document.querySelector('.search-input');
    const sidebarForm = filterSidebar.querySelector('.filters-form');
    if (searchInput && sidebarForm) {
        const hiddenSearchInput = sidebarForm.querySelector('input[name="q"]');
        if (hiddenSearchInput) {
            searchInput.addEventListener('input', function() {
                hiddenSearchInput.value = searchInput.value;
            });
        }
    }
});

