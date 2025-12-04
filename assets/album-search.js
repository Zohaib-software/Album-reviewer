// Prevent multiple initializations
if (window.albumSearchInitialized) {
    // Already initialized, skip
} else {
    window.albumSearchInitialized = true;
    
    function initAlbumSearch() {
        const albumsGrid = document.querySelector('.albums-grid');
        
        // Early return if elements don't exist
        if (!albumsGrid) return;
        
        // CRITICAL: Only initialize on albums page
        // Check 1: URL pathname must be exactly /album (not /album/123 or /track)
        const pathname = window.location.pathname;
        if (pathname !== '/album') {
            return; // Not on album index page
        }
        
        // Check 2: Tracks page has select[name="album"] in sidebar, albums page doesn't
        const sidebarForm = document.getElementById('albumFiltersForm');
        if (!sidebarForm || sidebarForm.querySelector('select[name="album"]')) {
            return; // This is tracks page, not albums
        }
        
        // All checks passed - this is definitely the albums page
        // Get search input from main search bar
        const searchInput = document.querySelector('.search-input');
        // Get filter inputs from sidebar form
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
        const DEBOUNCE_DELAY = 500; // Increased to allow more time for typing
        const SEARCH_COOLDOWN = 50; // Prevent duplicate searches within 50ms (reduced to allow faster typing)
        
        function getFormData() {
            // Get search value from main search input or hidden input in sidebar form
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
            // DEBUG: Log function entry
            console.log('🔍 performSearch called', { resetPage, isQueued, timestamp: new Date().toISOString() });
            
            // Prevent duplicate searches within cooldown period (but allow queued searches)
            if (!isQueued) {
                const now = Date.now();
                if (now - lastSearchTriggerTime < SEARCH_COOLDOWN) {
                    console.log('⏭️ Search skipped - too soon after last search');
                    return; // Skip this search, it's too soon after the last one
                }
                lastSearchTriggerTime = now;
            }
            
            // Cancel any in-flight request immediately
            if (currentAbortController) {
                console.log('🚫 Cancelling previous request');
                currentAbortController.abort();
                currentAbortController = null;
            }
            
            // If already searching, queue this request to run after current one completes
            if (isSearching) {
                console.log('⏳ Search already in progress, queuing request');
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
            
            // DEBUG: Log form data
            console.log('📋 Form Data:', formData);
            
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
            
            // DEBUG: Log request URL and parameters
            const requestUrl = `${window.location.pathname}?${params.toString()}`;
            console.log('🌐 Making request to:', requestUrl);
            console.log('📦 Request parameters:', Object.fromEntries(params));
            
            fetch(requestUrl, {
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                },
                signal: currentAbortController.signal
            })
            .then(response => {
                // DEBUG: Log response status
                console.log('📥 Response received:', {
                    status: response.status,
                    statusText: response.statusText,
                    ok: response.ok,
                    headers: Object.fromEntries(response.headers.entries())
                });
                
                // DEBUG: Read debug info from response header
                const debugHeader = response.headers.get('X-Debug-Info');
                if (debugHeader) {
                    try {
                        const debugInfo = JSON.parse(debugHeader);
                        console.group('🔍 SERVER DEBUG INFO');
                        console.log('📋 Received Parameters:', debugInfo.received_params);
                        console.log('🗄️ SQL Query:', debugInfo.sql);
                        console.log('📦 SQL Parameters:', debugInfo.sql_params);
                        console.log('📝 DQL:', debugInfo.dql);
                        console.log('📊 Pagination:', {
                            total: debugInfo.pagination.total_items,
                            currentPage: debugInfo.pagination.current_page,
                            itemsOnPage: debugInfo.pagination.items_on_page,
                            albumIds: debugInfo.pagination.album_ids,
                            albumTitles: debugInfo.pagination.album_titles
                        });
                        console.groupEnd();
                    } catch (e) {
                        console.error('Failed to parse debug info:', e);
                    }
                }
                
                if (!response.ok) {
                    throw new Error(`HTTP error! status: ${response.status}`);
                }
                return response.text();
            })
            .then(html => {
                // DEBUG: Log response content
                console.log('📄 Response HTML length:', html.length);
                console.log('📄 Response HTML preview:', html.substring(0, 200) + '...');
                
                if (!html || html.trim().length === 0) {
                    throw new Error('Empty response received');
                }
                try {
                    updateContent(html);
                    updateURL(params);
                    
                    // DEBUG: Log what was displayed
                    const displayedAlbums = document.querySelectorAll('.album-card');
                    console.log('✅ Content updated successfully');
                    console.log('🎨 Albums displayed:', displayedAlbums.length);
                    if (displayedAlbums.length > 0) {
                        const firstAlbum = displayedAlbums[0];
                        console.log('📝 First album:', {
                            title: firstAlbum.querySelector('h3')?.textContent,
                            artist: firstAlbum.querySelector('.album-artist')?.textContent,
                            rating: firstAlbum.querySelector('.rating-value-small')?.textContent
                        });
                    } else {
                        console.warn('⚠️ No albums found in response');
                        // Try to find "no results" message
                        const noResults = document.querySelector('.no-results');
                        if (noResults) {
                            console.warn('⚠️ "No albums found" message is displayed');
                        }
                    }
                } catch (error) {
                    console.error('❌ Error updating content:', error);
                    throw error;
                }
                isSearching = false;
                currentAbortController = null;
            })
            .catch(error => {
                if (error.name === 'AbortError') {
                    console.log('🚫 Request was aborted');
                    // Request was cancelled, reset state
                    isSearching = false;
                    currentAbortController = null;
                    return;
                }
                console.error('❌ Search error:', error);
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
        
        // Immediate search for select/date fields
        // Use a single delegated event listener to prevent duplicates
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
        document.addEventListener('DOMContentLoaded', initAlbumSearch);
    } else {
        initAlbumSearch();
    }
}

