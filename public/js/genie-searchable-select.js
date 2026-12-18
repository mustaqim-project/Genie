/**
 * GENIE ERP — Global Non-Destructive Searchable Dropdown Enhancer
 * Enhances all eligible <select> elements across the entire app without moving
 * or mutating <select> DOM nodes (preserves Alpine x-model, @change, x-for, onchange, required).
 */
(function () {
    'use strict';

    if (typeof window === 'undefined' || typeof document === 'undefined') {
        return;
    }
    if (window.GenieSearchableSelect) {
        return;
    }

    var popoverEl = null;
    var searchInputEl = null;
    var clearBtnEl = null;
    var countEl = null;
    var listEl = null;

    var activeSelect = null;
    var activeHighlightIdx = -1;
    var renderedItems = []; // [{ optIndex, disabled, el }]
    var suppressNextClick = false;
    var touchStartState = null;

    function isEnhanceableSelect(el) {
        if (!el || el.tagName !== 'SELECT') return false;
        if (el.disabled || el.multiple) return false;
        if (el.size && Number(el.size) > 1) return false;
        if (el.hasAttribute('data-no-search')) return false;
        if (el.closest && el.closest('[data-no-search-select]')) return false;
        return true;
    }

    function ensureFallbackStyles() {
        if (document.getElementById('genie-ss-fallback-style')) return;

        // Check if genie-layout.css already loaded .genie-ss-popover rules
        try {
            for (var i = 0; i < document.styleSheets.length; i++) {
                var sheet = document.styleSheets[i];
                if (sheet && sheet.href && sheet.href.indexOf('genie-layout.css') !== -1) {
                    return;
                }
            }
        } catch (_) {}

        var style = document.createElement('style');
        style.id = 'genie-ss-fallback-style';
        style.textContent = [
            '.genie-ss-popover{position:fixed;z-index:99999;display:flex;flex-direction:column;border-radius:16px;background:rgba(255,255,255,0.97);backdrop-filter:blur(18px);-webkit-backdrop-filter:blur(18px);border:1px solid rgba(15,23,42,0.1);box-shadow:0 20px 45px -12px rgba(15,23,42,0.22),0 0 0 1px rgba(15,23,42,0.04);overflow:hidden;font-family:inherit;color:#0f172a;}',
            '.dark .genie-ss-popover{background:rgba(36,36,38,0.97);border-color:rgba(255,255,255,0.14);color:#f8fafc;box-shadow:0 24px 50px -12px rgba(0,0,0,0.65);}',
            '.genie-ss-header{display:flex;align-items:center;gap:6px;padding:8px 10px;border-bottom:1px solid rgba(15,23,42,0.08);background:rgba(248,250,252,0.85);}',
            '.dark .genie-ss-header{border-bottom-color:rgba(255,255,255,0.1);background:rgba(255,255,255,0.03);}',
            '.genie-ss-search-icon{width:14px;height:14px;color:#64748b;flex-shrink:0;}',
            '.genie-ss-input{flex:1;min-width:0;border:0;outline:none;background:transparent;font-size:12px;line-height:1.4;color:inherit;padding:2px 0;}',
            '.genie-ss-input::placeholder{color:#94a3b8;}',
            '.genie-ss-clear{border:0;background:rgba(15,23,42,0.07);color:#475569;width:18px;height:18px;border-radius:9999px;font-size:12px;line-height:1;display:inline-flex;align-items:center;justify-content:center;cursor:pointer;flex-shrink:0;}',
            '.dark .genie-ss-clear{background:rgba(255,255,255,0.12);color:#cbd5e1;}',
            '.genie-ss-clear.is-hidden{display:none;}',
            '.genie-ss-count{font-size:10px;font-weight:700;font-family:ui-monospace,SFMono-Regular,Menlo,monospace;color:#0284c7;background:rgba(2,132,199,0.1);padding:2px 6px;border-radius:9999px;flex-shrink:0;}',
            '.dark .genie-ss-count{color:#38bdf8;background:rgba(56,189,248,0.15);}',
            '.genie-ss-list{overflow-y:auto;padding:5px;max-height:260px;}',
            '.genie-ss-group{padding:6px 8px 3px;font-size:10px;font-weight:700;text-transform:uppercase;letter-spacing:0.04em;color:#64748b;}',
            '.dark .genie-ss-group{color:#94a3b8;}',
            '.genie-ss-option{display:flex;align-items:center;justify-content:space-between;gap:8px;width:100%;text-align:left;padding:6px 9px;border:0;border-radius:10px;background:transparent;color:inherit;font-size:12px;font-weight:500;line-height:1.35;cursor:pointer;transition:background-color 0.12s ease,color 0.12s ease;}',
            '.genie-ss-option:hover,.genie-ss-option.is-active{background:rgba(2,132,199,0.1);color:#0284c7;}',
            '.dark .genie-ss-option:hover,.dark .genie-ss-option.is-active{background:rgba(56,189,248,0.16);color:#7dd3fc;}',
            '.genie-ss-option.is-selected{background:rgba(2,132,199,0.14);color:#0369a1;font-weight:700;}',
            '.dark .genie-ss-option.is-selected{background:rgba(56,189,248,0.22);color:#38bdf8;}',
            '.genie-ss-option.is-disabled{opacity:0.45;cursor:not-allowed;}',
            '.genie-ss-option.is-disabled:hover{background:transparent;color:inherit;}',
            '.genie-ss-check{width:14px;height:14px;flex-shrink:0;color:#0284c7;}',
            '.dark .genie-ss-check{color:#38bdf8;}',
            '.genie-ss-empty{padding:14px 10px;text-align:center;font-size:11.5px;color:#94a3b8;}'
        ].join('');
        document.head.appendChild(style);
    }

    function ensurePopover() {
        if (popoverEl) return popoverEl;

        ensureFallbackStyles();

        popoverEl = document.createElement('div');
        popoverEl.id = 'genie-searchable-select-popover';
        popoverEl.className = 'genie-ss-popover';
        popoverEl.style.display = 'none';
        popoverEl.setAttribute('role', 'dialog');
        popoverEl.setAttribute('aria-label', 'Pencarian pilihan dropdown');

        var header = document.createElement('div');
        header.className = 'genie-ss-header';

        var iconWrap = document.createElement('span');
        iconWrap.innerHTML = '<svg class="genie-ss-search-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="11" cy="11" r="8"/><path d="m21 21-4.3-4.3"/></svg>';
        header.appendChild(iconWrap.firstChild);

        searchInputEl = document.createElement('input');
        searchInputEl.type = 'text';
        searchInputEl.className = 'genie-ss-input';
        searchInputEl.placeholder = 'Cari pilihan...';
        searchInputEl.autocomplete = 'off';
        searchInputEl.spellcheck = false;
        header.appendChild(searchInputEl);

        clearBtnEl = document.createElement('button');
        clearBtnEl.type = 'button';
        clearBtnEl.className = 'genie-ss-clear is-hidden';
        clearBtnEl.title = 'Bersihkan pencarian';
        clearBtnEl.setAttribute('aria-label', 'Bersihkan pencarian');
        clearBtnEl.textContent = '×';
        header.appendChild(clearBtnEl);

        countEl = document.createElement('span');
        countEl.className = 'genie-ss-count';
        header.appendChild(countEl);

        listEl = document.createElement('div');
        listEl.className = 'genie-ss-list custom-scrollbar';
        listEl.setAttribute('role', 'listbox');

        popoverEl.appendChild(header);
        popoverEl.appendChild(listEl);
        document.body.appendChild(popoverEl);

        searchInputEl.addEventListener('input', function () {
            renderOptions(searchInputEl.value);
        });

        clearBtnEl.addEventListener('click', function (e) {
            e.preventDefault();
            e.stopPropagation();
            searchInputEl.value = '';
            renderOptions('');
            searchInputEl.focus();
        });

        searchInputEl.addEventListener('keydown', handlePopoverKeydown);
        popoverEl.addEventListener('keydown', handlePopoverKeydown);

        return popoverEl;
    }

    function collectSelectStructure(selectEl) {
        var entries = [];
        var flatOptions = Array.from(selectEl.options);
        var optionToIndex = new Map();
        for (var i = 0; i < flatOptions.length; i++) {
            optionToIndex.set(flatOptions[i], i);
        }

        var children = Array.from(selectEl.children);
        for (var c = 0; c < children.length; c++) {
            var child = children[c];
            if (child.tagName === 'OPTGROUP') {
                var groupLabel = (child.label || '').trim();
                var groupDisabled = Boolean(child.disabled);
                var opts = Array.from(child.children).filter(function (o) {
                    return o.tagName === 'OPTION' && !o.hidden;
                });
                if (opts.length > 0) {
                    entries.push({
                        type: 'group',
                        label: groupLabel,
                        options: opts.map(function (o) {
                            return {
                                optIndex: optionToIndex.get(o),
                                text: (o.textContent || o.label || '').trim(),
                                value: String(o.value || ''),
                                disabled: groupDisabled || Boolean(o.disabled),
                                selected: optionToIndex.get(o) === selectEl.selectedIndex,
                                groupLabel: groupLabel,
                            };
                        }),
                    });
                }
            } else if (child.tagName === 'OPTION' && !child.hidden) {
                entries.push({
                    type: 'option',
                    optIndex: optionToIndex.get(child),
                    text: (child.textContent || child.label || '').trim(),
                    value: String(child.value || ''),
                    disabled: Boolean(child.disabled),
                    selected: optionToIndex.get(child) === selectEl.selectedIndex,
                    groupLabel: '',
                });
            }
        }

        return entries;
    }

    function matchesQuery(opt, tokens) {
        if (!tokens.length) return true;
        var haystack = (opt.text + ' ' + opt.value + ' ' + opt.groupLabel).toLowerCase();
        for (var i = 0; i < tokens.length; i++) {
            if (haystack.indexOf(tokens[i]) === -1) {
                return false;
            }
        }
        return true;
    }

    function escapeRegExp(str) {
        return str.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
    }

    function scoreOptionMatch(opt, rawQueryLower, tokens) {
        var valLower = String(opt.value || '').toLowerCase().trim();
        var textLower = String(opt.text || '').toLowerCase().trim();
        var firstToken = tokens[0] || rawQueryLower;

        if (valLower === rawQueryLower || textLower.indexOf(rawQueryLower + ' -') === 0) {
            return 0;
        }
        if (valLower === firstToken || textLower.indexOf(firstToken + ' -') === 0) {
            return 1;
        }
        if (valLower.indexOf(rawQueryLower) === 0 || textLower.indexOf(rawQueryLower) === 0) {
            return 2;
        }
        if (valLower.indexOf(firstToken) === 0) {
            return 3;
        }

        var wordBoundaryRe = new RegExp('(?:^|[\\s\\-\\(\\/])' + escapeRegExp(firstToken));
        if (wordBoundaryRe.test(textLower)) {
            return 4;
        }

        return 5;
    }

    function createOptionButton(opt) {
        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'genie-ss-option';
        btn.setAttribute('role', 'option');
        btn.setAttribute('aria-selected', opt.selected ? 'true' : 'false');

        if (opt.selected) btn.classList.add('is-selected');
        if (opt.disabled) {
            btn.classList.add('is-disabled');
            btn.disabled = true;
        }

        var labelSpan = document.createElement('span');
        labelSpan.style.minWidth = '0';
        labelSpan.style.overflow = 'hidden';
        labelSpan.style.textOverflow = 'ellipsis';
        labelSpan.style.whiteSpace = 'nowrap';
        labelSpan.textContent = opt.text !== '' ? opt.text : (opt.value || '-');
        btn.appendChild(labelSpan);

        if (opt.selected) {
            var checkWrap = document.createElement('span');
            checkWrap.innerHTML = '<svg class="genie-ss-check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"/></svg>';
            btn.appendChild(checkWrap.firstChild);
        }

        var itemIdx = renderedItems.length;
        renderedItems.push({ optIndex: opt.optIndex, disabled: opt.disabled, el: btn });

        if (!opt.disabled) {
            btn.addEventListener('mouseenter', function () {
                setHighlight(itemIdx, false);
            });
            btn.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                selectOption(opt.optIndex);
            });
        }

        return btn;
    }

    function renderOptions(query) {
        if (!activeSelect || !listEl) return;

        var MAX_RENDERED_OPTIONS = 200;
        var rawQuery = String(query || '').trim();
        var tokens = rawQuery === '' ? [] : rawQuery.toLowerCase().split(/\s+/).filter(Boolean);

        if (clearBtnEl) {
            if (rawQuery.length > 0) {
                clearBtnEl.classList.remove('is-hidden');
            } else {
                clearBtnEl.classList.add('is-hidden');
            }
        }

        listEl.innerHTML = '';
        renderedItems = [];
        activeHighlightIdx = -1;

        var structure = collectSelectStructure(activeSelect);
        var matchCount = 0;
        var renderedCount = 0;
        var selectedItemIdx = -1;
        var deferredSelectedOpt = null;

        var frag = document.createDocumentFragment();

        if (tokens.length > 0) {
            var rawQueryLower = rawQuery.toLowerCase();
            var flatMatches = [];
            var orderSeq = 0;

            for (var si = 0; si < structure.length; si++) {
                var sEntry = structure[si];
                if (sEntry.type === 'group') {
                    for (var gi = 0; gi < sEntry.options.length; gi++) {
                        var gItem = sEntry.options[gi];
                        if (matchesQuery(gItem, tokens)) {
                            flatMatches.push({
                                opt: gItem,
                                score: scoreOptionMatch(gItem, rawQueryLower, tokens),
                                order: orderSeq++,
                            });
                        }
                    }
                } else if (matchesQuery(sEntry, tokens)) {
                    flatMatches.push({
                        opt: sEntry,
                        score: scoreOptionMatch(sEntry, rawQueryLower, tokens),
                        order: orderSeq++,
                    });
                }
            }

            flatMatches.sort(function (a, b) {
                if (a.score !== b.score) return a.score - b.score;
                return a.order - b.order;
            });

            matchCount = flatMatches.length;
            var lastGroupRendered = null;
            for (var mi = 0; mi < flatMatches.length && renderedCount < MAX_RENDERED_OPTIONS; mi++) {
                var mOpt = flatMatches[mi].opt;
                if (mOpt.groupLabel && mOpt.groupLabel !== lastGroupRendered) {
                    var mGrpHeader = document.createElement('div');
                    mGrpHeader.className = 'genie-ss-group';
                    mGrpHeader.textContent = mOpt.groupLabel;
                    frag.appendChild(mGrpHeader);
                    lastGroupRendered = mOpt.groupLabel;
                }
                if (mOpt.selected && !mOpt.disabled && selectedItemIdx === -1) {
                    selectedItemIdx = renderedItems.length;
                }
                frag.appendChild(createOptionButton(mOpt));
                renderedCount++;
            }
        } else {
            for (var i = 0; i < structure.length; i++) {
                var entry = structure[i];
                if (entry.type === 'group') {
                    var matchedGroupOpts = entry.options;
                    if (matchedGroupOpts.length === 0) continue;

                    matchCount += matchedGroupOpts.length;
                    if (renderedCount >= MAX_RENDERED_OPTIONS) {
                        for (var sg = 0; sg < matchedGroupOpts.length; sg++) {
                            if (matchedGroupOpts[sg].selected && !matchedGroupOpts[sg].disabled) {
                                deferredSelectedOpt = matchedGroupOpts[sg];
                            }
                        }
                        continue;
                    }

                    var grpHeader = document.createElement('div');
                    grpHeader.className = 'genie-ss-group';
                    grpHeader.textContent = entry.label;
                    frag.appendChild(grpHeader);

                    for (var g = 0; g < matchedGroupOpts.length; g++) {
                        var gOpt = matchedGroupOpts[g];
                        if (renderedCount < MAX_RENDERED_OPTIONS) {
                            if (gOpt.selected && !gOpt.disabled && selectedItemIdx === -1) {
                                selectedItemIdx = renderedItems.length;
                            }
                            frag.appendChild(createOptionButton(gOpt));
                            renderedCount++;
                        } else if (gOpt.selected && !gOpt.disabled) {
                            deferredSelectedOpt = gOpt;
                        }
                    }
                } else {
                    matchCount++;
                    if (renderedCount < MAX_RENDERED_OPTIONS) {
                        if (entry.selected && !entry.disabled && selectedItemIdx === -1) {
                            selectedItemIdx = renderedItems.length;
                        }
                        frag.appendChild(createOptionButton(entry));
                        renderedCount++;
                    } else if (entry.selected && !entry.disabled) {
                        deferredSelectedOpt = entry;
                    }
                }
            }
        }

        if (deferredSelectedOpt && tokens.length === 0 && selectedItemIdx === -1) {
            var selBtn = createOptionButton(deferredSelectedOpt);
            var selItem = renderedItems.pop();
            renderedItems.unshift(selItem);
            frag.insertBefore(selBtn, frag.firstChild);
            selectedItemIdx = 0;
        }

        if (matchCount > MAX_RENDERED_OPTIONS) {
            var moreNotice = document.createElement('div');
            moreNotice.className = 'genie-ss-empty';
            moreNotice.textContent = 'Menampilkan ' + MAX_RENDERED_OPTIONS + ' dari ' + matchCount + ' pilihan — ketik kode atau nama untuk mempersempit';
            frag.appendChild(moreNotice);
        }

        listEl.appendChild(frag);

        if (countEl) {
            countEl.textContent = String(matchCount);
        }

        if (matchCount === 0) {
            var empty = document.createElement('div');
            empty.className = 'genie-ss-empty';
            empty.textContent = 'Tidak ada pilihan yang cocok';
            listEl.appendChild(empty);
            return;
        }

        if (selectedItemIdx !== -1 && tokens.length === 0) {
            setHighlight(selectedItemIdx, true);
        } else {
            var firstEnabled = findNextEnabledIndex(-1, 1);
            if (firstEnabled !== -1) {
                setHighlight(firstEnabled, true);
            }
        }
    }

    function findNextEnabledIndex(fromIdx, step) {
        var total = renderedItems.length;
        if (total === 0) return -1;

        var idx = fromIdx;
        for (var i = 0; i < total; i++) {
            idx = (idx + step + total) % total;
            if (!renderedItems[idx].disabled) {
                return idx;
            }
        }
        return -1;
    }

    function setHighlight(itemIdx, scrollIntoView) {
        if (activeHighlightIdx >= 0 && renderedItems[activeHighlightIdx]) {
            renderedItems[activeHighlightIdx].el.classList.remove('is-active');
        }
        activeHighlightIdx = itemIdx;
        if (itemIdx >= 0 && renderedItems[itemIdx]) {
            var targetEl = renderedItems[itemIdx].el;
            targetEl.classList.add('is-active');
            if (scrollIntoView && typeof targetEl.scrollIntoView === 'function') {
                targetEl.scrollIntoView({ block: 'nearest' });
            }
        }
    }

    function handlePopoverKeydown(e) {
        if (!activeSelect) return;

        if (e.key === 'Escape' || e.key === 'Tab') {
            e.preventDefault();
            var targetToFocus = activeSelect;
            closePopover();
            if (targetToFocus && typeof targetToFocus.focus === 'function') {
                targetToFocus.focus();
            }
            return;
        }

        if (e.key === 'ArrowDown') {
            e.preventDefault();
            var next = findNextEnabledIndex(activeHighlightIdx, 1);
            if (next !== -1) setHighlight(next, true);
            return;
        }

        if (e.key === 'ArrowUp') {
            e.preventDefault();
            var prev = findNextEnabledIndex(activeHighlightIdx === -1 ? 0 : activeHighlightIdx, -1);
            if (prev !== -1) setHighlight(prev, true);
            return;
        }

        if (e.key === 'Home') {
            e.preventDefault();
            var first = findNextEnabledIndex(-1, 1);
            if (first !== -1) setHighlight(first, true);
            return;
        }

        if (e.key === 'End') {
            e.preventDefault();
            var last = findNextEnabledIndex(0, -1);
            if (last !== -1) setHighlight(last, true);
            return;
        }

        if (e.key === 'Enter') {
            e.preventDefault();
            var chosenIdx = activeHighlightIdx;
            if (chosenIdx < 0 || !renderedItems[chosenIdx] || renderedItems[chosenIdx].disabled) {
                chosenIdx = findNextEnabledIndex(-1, 1);
            }
            if (chosenIdx >= 0 && renderedItems[chosenIdx]) {
                selectOption(renderedItems[chosenIdx].optIndex);
            }
        }
    }

    function selectOption(optIndex) {
        if (!activeSelect) return;
        var selectEl = activeSelect;
        var changed = selectEl.selectedIndex !== optIndex;

        if (changed) {
            selectEl.selectedIndex = optIndex;
            selectEl.dispatchEvent(new Event('input', { bubbles: true }));
            selectEl.dispatchEvent(new Event('change', { bubbles: true }));
        }

        closePopover();
        if (typeof selectEl.focus === 'function') {
            selectEl.focus();
        }
    }

    function positionPopover(selectEl) {
        if (!popoverEl || !selectEl) return;

        var rect = selectEl.getBoundingClientRect();
        var vw = window.innerWidth || document.documentElement.clientWidth;
        var vh = window.innerHeight || document.documentElement.clientHeight;

        var width = Math.min(Math.max(rect.width, 250), Math.min(440, vw - 16));
        if (rect.width > 440) {
            width = Math.min(rect.width, vw - 16);
        }
        var left = Math.max(8, Math.min(rect.left, vw - width - 8));

        popoverEl.style.width = width + 'px';
        popoverEl.style.left = left + 'px';

        var spaceBelow = vh - rect.bottom - 10;
        var spaceAbove = rect.top - 10;
        var openBelow = spaceBelow >= 240 || spaceBelow >= spaceAbove;
        var availableHeight = Math.max(150, Math.min(340, openBelow ? spaceBelow : spaceAbove));

        if (listEl) {
            listEl.style.maxHeight = Math.max(100, availableHeight - 46) + 'px';
        }

        if (openBelow) {
            popoverEl.style.top = Math.max(8, rect.bottom + 6) + 'px';
            popoverEl.style.bottom = 'auto';
        } else {
            popoverEl.style.top = 'auto';
            popoverEl.style.bottom = Math.max(8, vh - rect.top + 6) + 'px';
        }
    }

    function openPopover(selectEl, initialQuery) {
        if (!isEnhanceableSelect(selectEl)) return;

        ensurePopover();
        activeSelect = selectEl;
        popoverEl.style.display = 'flex';

        if (searchInputEl) {
            searchInputEl.value = initialQuery ? String(initialQuery) : '';
        }

        renderOptions(searchInputEl ? searchInputEl.value : '');
        positionPopover(selectEl);

        if (searchInputEl) {
            searchInputEl.focus();
            if (initialQuery) {
                var len = searchInputEl.value.length;
                searchInputEl.setSelectionRange(len, len);
            }
        }
    }

    function closePopover() {
        if (!popoverEl) return;
        popoverEl.style.display = 'none';
        activeSelect = null;
        activeHighlightIdx = -1;
        renderedItems = [];
    }

    // Mouse interception on eligible <select>
    document.addEventListener('mousedown', function (e) {
        if (e.button !== 0) return;
        var selectEl = e.target && e.target.closest ? e.target.closest('select') : null;
        if (!selectEl) {
            if (popoverEl && popoverEl.style.display !== 'none' && !popoverEl.contains(e.target)) {
                closePopover();
            }
            return;
        }
        if (!isEnhanceableSelect(selectEl)) return;

        e.preventDefault();
        suppressNextClick = true;
        setTimeout(function () { suppressNextClick = false; }, 120);

        if (activeSelect === selectEl && popoverEl && popoverEl.style.display !== 'none') {
            closePopover();
            return;
        }

        if (typeof selectEl.focus === 'function') {
            selectEl.focus();
        }
        openPopover(selectEl, '');
    }, true);

    document.addEventListener('click', function (e) {
        if (!suppressNextClick) return;
        var selectEl = e.target && e.target.closest ? e.target.closest('select') : null;
        if (selectEl && isEnhanceableSelect(selectEl)) {
            e.preventDefault();
        }
    }, true);

    // Touch interception (prevents native mobile OS picker when tapping a <select>)
    document.addEventListener('touchstart', function (e) {
        var touch = e.touches && e.touches[0];
        if (!touch) return;

        var selectEl = e.target && e.target.closest ? e.target.closest('select') : null;
        if (!selectEl) {
            if (popoverEl && popoverEl.style.display !== 'none' && !popoverEl.contains(e.target)) {
                closePopover();
            }
            touchStartState = null;
            return;
        }
        if (!isEnhanceableSelect(selectEl)) {
            touchStartState = null;
            return;
        }

        touchStartState = {
            x: touch.clientX,
            y: touch.clientY,
            target: selectEl,
        };
    }, { capture: true, passive: true });

    document.addEventListener('touchend', function (e) {
        if (!touchStartState) return;
        var start = touchStartState;
        touchStartState = null;

        var touch = e.changedTouches && e.changedTouches[0];
        if (!touch) return;
        var dx = Math.abs(touch.clientX - start.x);
        var dy = Math.abs(touch.clientY - start.y);
        if (dx > 10 || dy > 10) return;

        if (!isEnhanceableSelect(start.target)) return;
        e.preventDefault();

        if (activeSelect === start.target && popoverEl && popoverEl.style.display !== 'none') {
            closePopover();
        } else {
            openPopover(start.target, '');
        }
    }, { capture: true, passive: false });

    // Keyboard interception on focused <select>
    document.addEventListener('keydown', function (e) {
        var target = e.target;
        if (!isEnhanceableSelect(target)) return;

        var isOpenKey = e.key === ' ' || e.key === 'Enter' || e.key === 'ArrowDown' || e.key === 'ArrowUp';
        var isTypeahead = e.key && e.key.length === 1 && !e.ctrlKey && !e.metaKey && !e.altKey;

        if (!isOpenKey && !isTypeahead) return;

        e.preventDefault();
        openPopover(target, isTypeahead && e.key !== ' ' ? e.key : '');
    }, true);

    // Dismiss on outside scroll or viewport resize (but NEVER when scrolling inside the popover!)
    window.addEventListener('scroll', function (e) {
        if (!activeSelect || !popoverEl || popoverEl.style.display === 'none') return;
        if (e.target && popoverEl.contains(e.target)) return;
        closePopover();
    }, true);

    window.addEventListener('resize', function () {
        if (activeSelect && popoverEl && popoverEl.style.display !== 'none') {
            positionPopover(activeSelect);
        }
    });

    window.GenieSearchableSelect = {
        open: function (selectEl, query) {
            openPopover(selectEl, query || '');
        },
        close: closePopover,
        isOpen: function () {
            return Boolean(popoverEl && popoverEl.style.display !== 'none');
        },
    };
})();
