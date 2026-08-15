document.addEventListener('DOMContentLoaded', function() {
    const collectionWrapper = document.querySelector('.tracks-collection-wrapper');
    if (!collectionWrapper) return;

    const addButton = document.querySelector('.add-track');
    const prototypeTemplate = document.getElementById('track-prototype');
    let index = parseInt(collectionWrapper.dataset.index) || 0;

    function getSelectedAlbumGenreId() {
        const sel = document.querySelector('select[name="album[genre]"]');
        if (sel && sel.value) {
            return sel.value;
        }
        if (window.genreOptions && window.genreOptions.length) {
            return String(window.genreOptions[0].id);
        }
        return '';
    }

    /**
     * Replace track rows with MusicBrainz data (same shape as /api/v1/releases/{mbid} "tracks").
     * @param {Array<{title: string, duration?: string|null}>} tracks
     */
    function applyMusicBrainzTracklist(tracks) {
        if (!prototypeTemplate || !Array.isArray(tracks)) {
            return;
        }
        collectionWrapper.querySelectorAll('.track-item').forEach(function (el) {
            el.remove();
        });
        index = 0;
        const genreId = getSelectedAlbumGenreId();
        tracks.forEach(function (t) {
            const title = (t && t.title) ? String(t.title) : '';
            if (!title) {
                return;
            }
            const duration = (t && t.duration) ? String(t.duration) : '';
            const prototype = prototypeTemplate.innerHTML.replace(/__name__/g, index);
            const newFormElement = document.createElement('div');
            newFormElement.innerHTML = prototype;
            const trackItemElement = newFormElement.firstElementChild;
            if (!trackItemElement) {
                return;
            }
            const titleInput = trackItemElement.querySelector('input[name*="[title]"]');
            const durationInput = trackItemElement.querySelector('input[name*="[duration]"]');
            const genreInput = trackItemElement.querySelector('select[name*="[genre]"]');
            if (titleInput) {
                titleInput.value = title;
            }
            if (durationInput) {
                durationInput.value = duration;
            }
            if (genreInput && genreId && window.genreOptions) {
                window.genreOptions.forEach(function (genre) {
                    const option = document.createElement('option');
                    option.value = genre.id;
                    option.textContent = genre.name;
                    if (String(genre.id) === String(genreId)) {
                        option.selected = true;
                    }
                    genreInput.appendChild(option);
                });
            }
            const trackFields = trackItemElement.querySelectorAll('.track-field');
            if (trackFields.length >= 3) {
                const titleReadonlyDiv = trackFields[0].querySelector('.track-field-readonly');
                if (titleReadonlyDiv) {
                    titleReadonlyDiv.textContent = title;
                }
                const durationReadonlyDiv = trackFields[1].querySelector('.track-field-readonly');
                if (durationReadonlyDiv) {
                    durationReadonlyDiv.textContent = duration;
                }
                const genreReadonlyDiv = trackFields[2].querySelector('.track-field-readonly');
                if (genreReadonlyDiv && genreInput) {
                    const selectedOption = genreInput.options[genreInput.selectedIndex];
                    if (selectedOption) {
                        genreReadonlyDiv.textContent = selectedOption.textContent;
                    }
                }
            }
            const newRemoveButton = trackItemElement.querySelector('.remove-track');
            if (newRemoveButton) {
                newRemoveButton.addEventListener('click', function () {
                    trackItemElement.remove();
                });
            }
            collectionWrapper.appendChild(trackItemElement);
            index += 1;
        });
        collectionWrapper.dataset.index = index;
    }

    window.applyMusicBrainzTracklist = applyMusicBrainzTracklist;

    const genreSelect = document.querySelector('select[name="album[genre]"]');
    if (genreSelect) {
        genreSelect.addEventListener('change', function () {
            const gid = genreSelect.value;
            if (!gid) {
                return;
            }
            collectionWrapper.querySelectorAll('select[name*="[genre]"]').forEach(function (sel) {
                sel.value = gid;
                const readonly = sel.closest('.track-field-genre');
                if (readonly) {
                    const ro = readonly.querySelector('.track-field-readonly');
                    const opt = sel.options[sel.selectedIndex];
                    if (ro && opt) {
                        ro.textContent = opt.textContent;
                    }
                }
            });
        });
    }

    if (addButton) {
        addButton.addEventListener('click', function() {
            openTrackModal();
        });
    }
    
    const trackModal = document.getElementById('track-selection-modal');
    const trackModalClose = document.querySelector('.track-modal-close');
    const trackModalCancel = document.querySelector('.track-modal-cancel');
    const trackModalOverlay = document.querySelector('.track-modal-overlay');
    const trackSearchInput = document.getElementById('track-search-input');
    const trackModalList = document.getElementById('track-modal-list');
    
    function openTrackModal() {
        if (trackModal) {
            trackModal.classList.add('active');
            if (trackSearchInput) {
                trackSearchInput.value = '';
                trackSearchInput.focus();
            }
            filterTracks('');
        }
    }
    
    function closeTrackModal() {
        if (trackModal) {
            trackModal.classList.remove('active');
        }
    }
    
    function filterTracks(searchTerm) {
        if (!trackModalList) return;
        const items = trackModalList.querySelectorAll('.track-modal-item');
        const term = searchTerm.toLowerCase();
        
        items.forEach(item => {
            const title = item.dataset.trackTitle.toLowerCase();
            const meta = item.textContent.toLowerCase();
            if (title.includes(term) || meta.includes(term)) {
                item.classList.remove('hidden');
            } else {
                item.classList.add('hidden');
            }
        });
    }
    
    if (trackModalClose) {
        trackModalClose.addEventListener('click', closeTrackModal);
    }
    
    if (trackModalCancel) {
        trackModalCancel.addEventListener('click', closeTrackModal);
    }
    
    if (trackModalOverlay) {
        trackModalOverlay.addEventListener('click', closeTrackModal);
    }

    document.addEventListener('keydown', function(e) {
        if (e.key !== 'Escape' || !trackModal || !trackModal.classList.contains('active')) {
            return;
        }
        closeTrackModal();
    });
    
    if (trackSearchInput) {
        trackSearchInput.addEventListener('input', function(e) {
            filterTracks(e.target.value);
        });
    }
    
    if (trackModalList) {
        trackModalList.addEventListener('click', function(e) {
            const trackItem = e.target.closest('.track-modal-item');
            if (!trackItem || trackItem.dataset.disabled === 'true') {
                return;
            }
            
            const trackTitle = trackItem.dataset.trackTitle;
            const trackDuration = trackItem.dataset.trackDuration || '';
            const trackGenreId = trackItem.dataset.trackGenreId;
            
            if (!prototypeTemplate) return;
            
            const prototype = prototypeTemplate.innerHTML.replace(/__name__/g, index);
            const newFormElement = document.createElement('div');
            newFormElement.innerHTML = prototype;
            const trackItemElement = newFormElement.firstElementChild;
            
            const titleInput = trackItemElement.querySelector('input[name*="[title]"]');
            const durationInput = trackItemElement.querySelector('input[name*="[duration]"]');
            const genreInput = trackItemElement.querySelector('select[name*="[genre]"]');
            
            if (titleInput) titleInput.value = trackTitle;
            if (durationInput) durationInput.value = trackDuration;
            
            if (genreInput && trackGenreId && window.genreOptions) {
                window.genreOptions.forEach(genre => {
                    const option = document.createElement('option');
                    option.value = genre.id;
                    option.textContent = genre.name;
                    if (parseInt(genre.id) === parseInt(trackGenreId)) {
                        option.selected = true;
                    }
                    genreInput.appendChild(option);
                });
            }
            
            const trackFields = trackItemElement.querySelectorAll('.track-field');
            if (trackFields.length >= 3) {
                const titleReadonlyDiv = trackFields[0].querySelector('.track-field-readonly');
                if (titleReadonlyDiv) titleReadonlyDiv.textContent = trackTitle;
                
                const durationReadonlyDiv = trackFields[1].querySelector('.track-field-readonly');
                if (durationReadonlyDiv) durationReadonlyDiv.textContent = trackDuration;
                
                const genreReadonlyDiv = trackFields[2].querySelector('.track-field-readonly');
                if (genreReadonlyDiv && genreInput) {
                    const selectedOption = genreInput.options[genreInput.selectedIndex];
                    if (selectedOption) {
                        genreReadonlyDiv.textContent = selectedOption.textContent;
                    }
                }
            }
            
            collectionWrapper.appendChild(trackItemElement);
            index++;
            collectionWrapper.dataset.index = index;
            
            trackItem.classList.add('track-in-album');
            trackItem.dataset.disabled = 'true';
            const checkmark = document.createElement('span');
            checkmark.className = 'track-modal-checkmark';
            checkmark.textContent = '✓';
            trackItem.appendChild(checkmark);
            
            const newRemoveButton = trackItemElement.querySelector('.remove-track');
            if (newRemoveButton) {
                newRemoveButton.addEventListener('click', function() {
                    trackItem.classList.remove('track-in-album');
                    trackItem.removeAttribute('data-disabled');
                    const existingCheckmark = trackItem.querySelector('.track-modal-checkmark');
                    if (existingCheckmark) {
                        existingCheckmark.remove();
                    }
                    trackItemElement.remove();
                });
            }
            
            closeTrackModal();
        });
    }

    collectionWrapper.addEventListener('click', function(e) {
        if (e.target.classList.contains('remove-track')) {
            const trackItem = e.target.closest('.track-item');
            if (trackItem) {
                const titleInput = trackItem.querySelector('input[name*="[title]"]');
                if (titleInput && titleInput.value) {
                    const trackTitle = titleInput.value;
                    const modalItems = document.querySelectorAll('.track-modal-item');
                    modalItems.forEach(modalItem => {
                        if (modalItem.dataset.trackTitle === trackTitle && modalItem.classList.contains('track-in-album')) {
                            modalItem.classList.remove('track-in-album');
                            modalItem.removeAttribute('data-disabled');
                            const checkmark = modalItem.querySelector('.track-modal-checkmark');
                            if (checkmark) {
                                checkmark.remove();
                            }
                        }
                    });
                }
                trackItem.remove();
            }
        }
    });
});

