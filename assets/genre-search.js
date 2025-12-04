// Prevent multiple initializations
if (window.genreSearchInitialized) {
    // Already initialized, skip
} else {
    window.genreSearchInitialized = true;
    
    function initGenreSearch() {
        const filtersForm = document.querySelector('.filters-form');
        const genresGrid = document.querySelector('.genres-grid');
        const paginationWrapper = document.querySelector('.pagination-wrapper');
        
        // Early return if elements don't exist
        if (!filtersForm || !genresGrid) return;
        
        // CRITICAL: Only initialize on genre index page
        // Check 1: URL pathname must be exactly /genre (not /genre/123)
        const pathname = window.location.pathname;
        if (pathname !== '/genre') {
            return; // Not on genre index page
        }
        
        // Check 2: Form action must be for genre index
        const formAction = filtersForm.getAttribute('action') || '';
        if (!formAction.includes('app_genre_index') && !formAction.includes('/genre')) {
            return; // Not the genres search form
        }
        
        // All checks passed - this is definitely the genres page
        const searchInput = document.querySelector('input[name="q"]');
        
        let searchTimeout;
        let isSearching = false;
        let currentAbortController = null;
        let lastSearchTriggerTime = 0;
        const DEBOUNCE_DELAY = 500; // Increased to allow more time for typing
        const SEARCH_COOLDOWN = 50; // Prevent duplicate searches within 50ms
        
        function performSearch(resetPage = true, isQueued = false) {
            // Prevent duplicate searches within cooldown period (but allow queued searches)
            if (!isQueued) {
                const now = Date.now();
                if (now - lastSearchTriggerTime < SEARCH_COOLDOWN) {
                    return; // Skip this search, it's too soon after the last one
                }
                lastSearchTriggerTime = now;
            }
            
            // Cancel any in-flight request immediately (only if we're actually going to search)
            if (currentAbortController) {
                currentAbortController.abort();
                currentAbortController = null;
            }
            
            // If already searching, queue this request to run after current one completes
            if (isSearching) {
                // Store the parameters and retry after a short delay
                setTimeout(function() {
                    performSearch(resetPage, true); // Mark as queued
                }, 50);
                return;
            }
            
            isSearching = true;
            currentAbortController = new AbortController();
            
            const query = searchInput ? searchInput.value : '';
            const page = resetPage ? '1' : (new URLSearchParams(window.location.search).get('page') || '1');
            
            const params = new URLSearchParams();
            if (query) params.set('q', query);
            if (page && page !== '1') params.set('page', page);
            
            fetch(`${window.location.pathname}?${params.toString()}`, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: currentAbortController.signal
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.text();
            })
            .then(html => {
                if (!html || html.trim().length === 0) {
                    throw new Error('Empty response received');
                }
                try {
                    updateContent(html);
                    updateURL(params);
                } catch (error) {
                    console.error('Error updating content:', error);
                    throw error;
                }
                isSearching = false;
                currentAbortController = null;
            })
            .catch(error => {
                if (error.name === 'AbortError') {
                    // Request was cancelled, reset state
                    isSearching = false;
                    currentAbortController = null;
                    return;
                }
                console.error('Search error:', error);
                isSearching = false;
                currentAbortController = null;
            });
        }
        
        function updateURL(params) {
            const newURL = params.toString() 
                ? `${window.location.pathname}?${params.toString()}`
                : window.location.pathname;
            window.history.pushState({}, '', newURL);
        }

        function updateContent(html) {
            const parser = new DOMParser();
            const doc = parser.parseFromString(html, 'text/html');
            const newGenresGrid = doc.querySelector('.genres-grid');
            const newPagination = doc.querySelector('.pagination-wrapper');
            
            // Re-query the current elements in case they changed
            const currentGenresGrid = document.querySelector('.genres-grid');
            const currentPaginationWrapper = document.querySelector('.pagination-wrapper');
            
            if (newGenresGrid && currentGenresGrid) {
                currentGenresGrid.innerHTML = newGenresGrid.innerHTML;
            }
            
            if (newPagination && currentPaginationWrapper) {
                currentPaginationWrapper.innerHTML = newPagination.innerHTML;
            } else if (!newPagination && currentPaginationWrapper) {
                currentPaginationWrapper.innerHTML = '';
            }
        }
        
        // Debounced search for input field
        if (searchInput) {
            searchInput.addEventListener('input', function(e) {
                // Clear any existing timeout
                if (searchTimeout) {
                    clearTimeout(searchTimeout);
                    searchTimeout = null;
                }
                // Set new timeout for debounced search
                searchTimeout = setTimeout(function() {
                    searchTimeout = null; // Clear the timeout variable when it executes
                    performSearch(true);
                }, DEBOUNCE_DELAY);
            });
            
            // Handle Enter key specifically on search input - cancel debounce and search immediately
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    // Cancel any pending debounced search and clear the timeout variable
                    if (searchTimeout) {
                        clearTimeout(searchTimeout);
                        searchTimeout = null;
                    }
                    performSearch(true); // Search immediately
                }
            }, { passive: false, capture: true });
        }
        
        // Form submit handler - prevent native form submission
        // Only handle submit if it wasn't already triggered by Enter key (which is handled by keydown)
        if (filtersForm) {
            filtersForm.addEventListener('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                if (searchTimeout) {
                    clearTimeout(searchTimeout);
                    searchTimeout = null;
                }
                // Only perform search if not triggered recently (likely by Enter key)
                const now = Date.now();
                if (now - lastSearchTriggerTime >= SEARCH_COOLDOWN) {
                    performSearch(true);
                }
            }, { passive: false, capture: true });
        }
        
        // Pagination click handler
        document.addEventListener('click', function(e) {
            const paginationLink = e.target.closest('.pagination-wrapper a');
            if (paginationLink) {
                e.preventDefault();
                const href = paginationLink.getAttribute('href');
                if (href) {
                    const url = new URL(href, window.location.origin);
                    const page = url.searchParams.get('page') || '1';
                    const query = searchInput ? searchInput.value : '';
                    
                    const params = new URLSearchParams();
                    if (query) params.set('q', query);
                    if (page && page !== '1') params.set('page', page);
                    
                    fetch(`${window.location.pathname}?${params.toString()}`, {
                        headers: {
                            'X-Requested-With': 'XMLHttpRequest'
                        }
                    })
                    .then(response => response.text())
                    .then(html => {
                        updateContent(html);
                        updateURL(params);
                        window.scrollTo({ top: 0, behavior: 'smooth' });
                    })
                    .catch(error => {
                        console.error('Pagination error:', error);
                        window.location.href = href;
                    });
                }
            }
        });
    }
    
    // Initialize on DOM ready
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGenreSearch);
    } else {
        initGenreSearch();
    }
}
