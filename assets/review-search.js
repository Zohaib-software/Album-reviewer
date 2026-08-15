// Prevent multiple initializations
if (window.reviewSearchInitialized) {
} else {
    window.reviewSearchInitialized = true;
    
    function initReviewSearch() {
        const reviewsGrid = document.querySelector('.reviews-grid');
        
        if (!reviewsGrid) return;
        
        const pathname = window.location.pathname;
        if (pathname !== '/reviews') {
            return;
        }
        
        const filtersForm = document.querySelector('#filterSidebar .filters-form');
        if (!filtersForm) return;
        
        const searchInput = document.querySelector('.search-input');
        const albumSelect = filtersForm.querySelector('select[name="album"]');
        const trackSelect = filtersForm.querySelector('select[name="track"]');
        const ratingSelect = filtersForm.querySelector('select[name="rating"]');
        const usernameSelect = filtersForm.querySelector('select[name="username"]');
        const dateFromInput = filtersForm.querySelector('input[name="dateFrom"]');
        const dateToInput = filtersForm.querySelector('input[name="dateTo"]');
        const sortSelect = filtersForm.querySelector('select[name="sort"]');
        const paginationWrapper = document.querySelector('.navigation');
        
        let searchTimeout;
        let isSearching = false;
        let currentAbortController = null;
        let lastSearchTriggerTime = 0;
        const DEBOUNCE_DELAY = 500;
        const SEARCH_COOLDOWN = 50;
        
        function getFormData() {
            const searchValue = searchInput ? searchInput.value : (filtersForm ? (filtersForm.querySelector('input[name="q"]')?.value || '') : '');
            return {
                q: searchValue,
                album: albumSelect ? albumSelect.value : '0',
                track: trackSelect ? trackSelect.value : '0',
                rating: ratingSelect ? ratingSelect.value : '0',
                username: usernameSelect ? usernameSelect.value : '0',
                dateFrom: dateFromInput ? dateFromInput.value : '',
                dateTo: dateToInput ? dateToInput.value : '',
                sort: sortSelect ? sortSelect.value : 'newest'
            };
        }
        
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
            
            const formData = getFormData();
            const page = resetPage ? '1' : (new URLSearchParams(window.location.search).get('page') || '1');
            
            const params = new URLSearchParams();
            if (formData.q) params.set('q', formData.q);
            if (formData.album && formData.album !== '0') params.set('album', formData.album);
            if (formData.track && formData.track !== '0') params.set('track', formData.track);
            if (formData.rating && formData.rating !== '0') params.set('rating', formData.rating);
            if (formData.username && formData.username !== '0') params.set('username', formData.username);
            if (formData.dateFrom) params.set('dateFrom', formData.dateFrom);
            if (formData.dateTo) params.set('dateTo', formData.dateTo);
            if (formData.sort && formData.sort !== 'newest') params.set('sort', formData.sort);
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
            const newReviewsGrid = doc.querySelector('.reviews-grid');
            const newPagination = doc.querySelector('.navigation');
            
            if (newReviewsGrid) {
                reviewsGrid.innerHTML = newReviewsGrid.innerHTML;
            }
            
            if (newPagination && paginationWrapper) {
                paginationWrapper.innerHTML = newPagination.innerHTML;
            } else if (!newPagination && paginationWrapper) {
                paginationWrapper.innerHTML = '';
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
            filtersForm.addEventListener('change', function(e) {
                const target = e.target;
                if (target && (target.tagName === 'SELECT' || target.type === 'date')) {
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
            const paginationLink = e.target.closest('.navigation a');
            if (paginationLink) {
                e.preventDefault();
                const href = paginationLink.getAttribute('href');
                if (href) {
                    const url = new URL(href, window.location.origin);
                    const page = url.searchParams.get('page') || '1';
                    const formData = getFormData();
                    
                    const params = new URLSearchParams();
                    if (formData.q) params.set('q', formData.q);
                    if (formData.album && formData.album !== '0') params.set('album', formData.album);
                    if (formData.track && formData.track !== '0') params.set('track', formData.track);
                    if (formData.rating && formData.rating !== '0') params.set('rating', formData.rating);
                    if (formData.username && formData.username !== '0') params.set('username', formData.username);
                    if (formData.dateFrom) params.set('dateFrom', formData.dateFrom);
                    if (formData.dateTo) params.set('dateTo', formData.dateTo);
                    if (formData.sort && formData.sort !== 'newest') params.set('sort', formData.sort);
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
        document.addEventListener('DOMContentLoaded', initReviewSearch);
    } else {
        initReviewSearch();
    }
}
