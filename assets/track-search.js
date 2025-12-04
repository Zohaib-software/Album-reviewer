// Prevent multiple initializations
if (window.trackSearchInitialized) {
    // Already initialized, skip
} else {
    window.trackSearchInitialized = true;
    
    function initTrackSearch() {
        // CRITICAL: Only initialize on tracks page
        // Check 1: URL pathname must be exactly /track (not /track/123 or /album)
        const pathname = window.location.pathname;
        if (pathname !== '/track') {
            return; // Not on track index page
        }
        
        // Check 2: Tracks page has select[name="album"] in sidebar, albums page doesn't
        const filtersForm = document.getElementById('trackFiltersForm');
        if (!filtersForm || !filtersForm.querySelector('select[name="album"]')) {
            return; // This is albums page, not tracks
        }
        
        // All checks passed - this is definitely the tracks page
        const searchInput = document.querySelector('.search-input');
        const albumSelect = filtersForm.querySelector('select[name="album"]');
        const artistSelect = filtersForm.querySelector('select[name="artist"]');
        const genreSelect = filtersForm.querySelector('select[name="genre"]');
        const ratingSelect = filtersForm.querySelector('select[name="rating"]');
        const usernameSelect = filtersForm.querySelector('select[name="username"]');
        const dateFromInput = filtersForm.querySelector('input[name="dateFrom"]');
        const dateToInput = filtersForm.querySelector('input[name="dateTo"]');
        const sortSelect = filtersForm.querySelector('select[name="sort"]');
        const tracksGrid = document.querySelector('.albums-grid');
        const paginationWrapper = document.querySelector('.pagination-wrapper');
        
        let searchTimeout;
        let isSearching = false;
        let currentAbortController = null;
        let lastSearchTriggerTime = 0;
        const DEBOUNCE_DELAY = 500; // Increased to allow more time for typing
        const SEARCH_COOLDOWN = 50; // Prevent duplicate searches within 50ms (reduced to allow faster typing)
        
        function getFormData() {
            // Get search value from main search input or hidden input in sidebar form
            const searchValue = searchInput ? searchInput.value : (filtersForm ? (filtersForm.querySelector('input[name="q"]')?.value || '') : '');
            return {
                q: searchValue,
                album: albumSelect ? albumSelect.value : '0',
                artist: artistSelect ? artistSelect.value : '',
                genre: genreSelect ? genreSelect.value : '0',
                rating: ratingSelect ? ratingSelect.value : '0',
                username: usernameSelect ? usernameSelect.value : '0',
                dateFrom: dateFromInput ? dateFromInput.value : '',
                dateTo: dateToInput ? dateToInput.value : '',
                sort: sortSelect ? sortSelect.value : 'title_asc'
            };
        }
        
        function performSearch(resetPage = true, isQueued = false) {
            // Prevent duplicate searches within cooldown period (but allow queued searches)
            // This prevents rapid-fire from multiple event sources (e.g., Enter key + form submit)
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
            
            const formData = getFormData();
            const page = resetPage ? '1' : (new URLSearchParams(window.location.search).get('page') || '1');
            
            const params = new URLSearchParams();
            if (formData.q) params.set('q', formData.q);
            if (formData.album && formData.album !== '0') params.set('album', formData.album);
            if (formData.artist) params.set('artist', formData.artist);
            if (formData.genre && formData.genre !== '0') params.set('genre', formData.genre);
            if (formData.rating && formData.rating !== '0') params.set('rating', formData.rating);
            if (formData.username && formData.username !== '0') params.set('username', formData.username);
            if (formData.dateFrom) params.set('dateFrom', formData.dateFrom);
            if (formData.dateTo) params.set('dateTo', formData.dateTo);
            if (formData.sort && formData.sort !== 'title_asc') params.set('sort', formData.sort);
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
            const newGrid = doc.querySelector('.albums-grid');
            const newPagination = doc.querySelector('.pagination-wrapper');
            const newSection = doc.querySelector('.genre-albums-section');
            
            // Re-query the current elements in case they changed
            const currentTracksGrid = document.querySelector('.albums-grid');
            const currentPaginationWrapper = document.querySelector('.pagination-wrapper');
            
            if (newSection) {
                // Replace the entire section to maintain structure
                const currentSection = document.querySelector('.genre-albums-section');
                if (currentSection && newSection) {
                    currentSection.innerHTML = newSection.innerHTML;
                }
            } else if (newGrid && currentTracksGrid) {
                currentTracksGrid.innerHTML = newGrid.innerHTML;
            }
            
            if (newPagination && currentPaginationWrapper) {
                currentPaginationWrapper.innerHTML = newPagination.innerHTML;
            } else if (!newPagination && currentPaginationWrapper) {
                currentPaginationWrapper.innerHTML = '';
            }
            
            // Note: Event listeners are attached to document/form, so they persist
            // No need to re-initialize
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
        
        // Immediate search for select/date fields - use delegated event listener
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
                    const formData = getFormData();
                    
                    const params = new URLSearchParams();
                    if (formData.q) params.set('q', formData.q);
                    if (formData.album && formData.album !== '0') params.set('album', formData.album);
                    if (formData.artist) params.set('artist', formData.artist);
                    if (formData.genre && formData.genre !== '0') params.set('genre', formData.genre);
                    if (formData.rating && formData.rating !== '0') params.set('rating', formData.rating);
                    if (formData.username && formData.username !== '0') params.set('username', formData.username);
                    if (formData.dateFrom) params.set('dateFrom', formData.dateFrom);
                    if (formData.dateTo) params.set('dateTo', formData.dateTo);
                    if (formData.sort && formData.sort !== 'title_asc') params.set('sort', formData.sort);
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
        document.addEventListener('DOMContentLoaded', initTrackSearch);
    } else {
        initTrackSearch();
    }
}

