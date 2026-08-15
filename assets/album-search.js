// Prevent multiple initializations
if (window.albumSearchInitialized) {
} else {
    window.albumSearchInitialized = true;
    
    function initAlbumSearch() {
        const albumsGrid = document.querySelector('.albums-grid');
        
        if (!albumsGrid) return;
        
        const pathname = window.location.pathname;
        if (pathname !== '/albums') {
            return;
        }
        
        const sidebarForm = document.getElementById('albumFiltersForm');
        if (!sidebarForm || sidebarForm.querySelector('select[name="album"]')) {
            return;
        }
        
        const searchInput = document.querySelector('.search-input');
        const filtersForm = sidebarForm;
        const genreSelect = filtersForm ? filtersForm.querySelector('select[name="genre"]') : null;
        const artistSelect = filtersForm ? filtersForm.querySelector('select[name="artist"]') : null;
        const ratingSelect = filtersForm ? filtersForm.querySelector('select[name="rating"]') : null;
        const usernameSelect = filtersForm ? filtersForm.querySelector('select[name="username"]') : null;
        const dateFromInput = filtersForm ? filtersForm.querySelector('input[name="dateFrom"]') : null;
        const dateToInput = filtersForm ? filtersForm.querySelector('input[name="dateTo"]') : null;
        const sortSelect = filtersForm ? filtersForm.querySelector('select[name="sort"]') : null;
        const paginationWrapper = document.querySelector('.pagination-wrapper');
        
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
                genre: genreSelect ? genreSelect.value : '0',
                artist: artistSelect ? artistSelect.value : '',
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
            if (formData.genre && formData.genre !== '0') params.set('genre', formData.genre);
            if (formData.artist) params.set('artist', formData.artist);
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
                updateContent(html);
                updateURL(params);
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
            const newAlbumsGrid = doc.querySelector('.albums-grid');
            const newPagination = doc.querySelector('.pagination-wrapper');
            
            if (newAlbumsGrid) {
                albumsGrid.innerHTML = newAlbumsGrid.innerHTML;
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
            const paginationLink = e.target.closest('.pagination-wrapper a');
            if (paginationLink) {
                e.preventDefault();
                const href = paginationLink.getAttribute('href');
                if (href) {
                    const url = new URL(href, window.location.origin);
                    const page = url.searchParams.get('page') || '1';
                    const formData = getFormData();
                    
                    const params = new URLSearchParams();
                    if (formData.q) params.set('q', formData.q);
                    if (formData.genre && formData.genre !== '0') params.set('genre', formData.genre);
                    if (formData.artist) params.set('artist', formData.artist);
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
        document.addEventListener('DOMContentLoaded', initAlbumSearch);
    } else {
        initAlbumSearch();
    }
}

