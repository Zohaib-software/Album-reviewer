// Filter Sidebar Toggle Functionality
document.addEventListener('DOMContentLoaded', function() {
    const filterToggleBtn = document.getElementById('filterToggleBtn');
    const filterCloseBtn = document.getElementById('filterCloseBtn');
    const filterSidebar = document.getElementById('filterSidebar');
    const filterOverlay = document.getElementById('filterOverlay');
    const filterBadge = document.getElementById('filterBadge');
    
    if (!filterToggleBtn || !filterSidebar || !filterOverlay) {
        return; // Elements don't exist on this page
    }

    // Check if any filters are active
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
        
        // Check sort (only if not default 'newest')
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

    // Open sidebar
    function openSidebar() {
        filterSidebar.classList.add('active');
        filterOverlay.classList.add('active');
        document.body.style.overflow = 'hidden';
    }

    // Close sidebar
    function closeSidebar() {
        filterSidebar.classList.remove('active');
        filterOverlay.classList.remove('active');
        document.body.style.overflow = '';
    }

    // Toggle sidebar
    if (filterToggleBtn) {
        filterToggleBtn.addEventListener('click', function(e) {
            e.preventDefault();
            openSidebar();
        });
    }

    // Close button
    if (filterCloseBtn) {
        filterCloseBtn.addEventListener('click', function(e) {
            e.preventDefault();
            closeSidebar();
        });
    }

    // Close on overlay click
    if (filterOverlay) {
        filterOverlay.addEventListener('click', function() {
            closeSidebar();
        });
    }

    // Close on Escape key
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && filterSidebar.classList.contains('active')) {
            closeSidebar();
        }
    });

    // Check for active filters on page load
    checkActiveFilters();

    // Sync search input when typing (for real-time updates)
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

