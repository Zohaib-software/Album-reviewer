// Prevent multiple initializations
if (window.genreSearchInitialized) {
} else {
    window.genreSearchInitialized = true;
    
    function initGenreSearch() {
        const filtersForm = document.querySelector('.filters-form');
        const genresGrid = document.querySelector('.genres-grid');
        const paginationWrapper = document.querySelector('.pagination-wrapper');
        
        if (!filtersForm || !genresGrid) return;
        
        const pathname = window.location.pathname;
        if (pathname !== '/genres') {
            return;
        }
        
        const formAction = filtersForm.getAttribute('action') || '';
        if (!formAction.includes('app_genre_index') && !formAction.includes('/genres')) {
            return;
        }
        
        const searchInput = document.querySelector('input[name="q"]');
        
        let searchTimeout;
        let isSearching = false;
        let currentAbortController = null;
        let lastSearchTriggerTime = 0;
        const DEBOUNCE_DELAY = 500;
        const SEARCH_COOLDOWN = 50;
        
        function performSearch(resetPage = true, isQueued = false) {
            if (!isQueued) {
                const now = Date.now();
                if (now - lastSearchTriggerTime < SEARCH_COOLDOWN) {
                    return;
                }
                lastSearchTriggerTime = now;
            }
            
            if (currentAbortController) {
                currentAbortController.abort();
                currentAbortController = null;
            }
            
            if (isSearching) {
                setTimeout(function() {
                    performSearch(resetPage, true);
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
                    throw error;
                }
                isSearching = false;
                currentAbortController = null;
            })
            .catch(error => {
                if (error.name === 'AbortError') {
                    isSearching = false;
                    currentAbortController = null;
                    return;
                }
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
        
        if (searchInput) {
            searchInput.addEventListener('input', function(e) {
                if (searchTimeout) {
                    clearTimeout(searchTimeout);
                    searchTimeout = null;
                }
                searchTimeout = setTimeout(function() {
                    searchTimeout = null;
                    performSearch(true);
                }, DEBOUNCE_DELAY);
            });
            
            searchInput.addEventListener('keydown', function(e) {
                if (e.key === 'Enter') {
                    e.preventDefault();
                    e.stopPropagation();
                    e.stopImmediatePropagation();
                    if (searchTimeout) {
                        clearTimeout(searchTimeout);
                        searchTimeout = null;
                    }
                    performSearch(true);
                }
            }, { passive: false, capture: true });
        }
        
        if (filtersForm) {
            filtersForm.addEventListener('submit', function(e) {
                e.preventDefault();
                e.stopPropagation();
                e.stopImmediatePropagation();
                if (searchTimeout) {
                    clearTimeout(searchTimeout);
                    searchTimeout = null;
                }
                const now = Date.now();
                if (now - lastSearchTriggerTime >= SEARCH_COOLDOWN) {
                    performSearch(true);
                }
            }, { passive: false, capture: true });
        }
        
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
                    .catch(() => {
                        window.location.href = href;
                    });
                }
            }
        });
    }
    
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initGenreSearch);
    } else {
        initGenreSearch();
    }
}
