/*!
 * Qidus Ethiopian Calendar Datepicker
 * Ethiopian-only UI aligned with melakudemeke/kenat-php MonthGrid & Utils math.
 * Strict-CSP compliant: zero innerHTML, zero eval, zero inline style mutations.
 */
(function () {
    'use strict';

    // Exact JDN anchor matching melakudemeke/kenat-php Utils::getWeekday (Meskerem 1, 1964 E.C. = 1971-09-12).
    var EPOCH_YEAR = 1964;
    var EPOCH_JDN = 2441207;
    var DEFAULT_CONFIG = {
        locale: 'en',
        era: 'E.C.',
        weekStart: 1,
        minYear: 1900,
        maxYear: 2090,
        today: { year: 2019, month: 4, day: 8 },
        months: [
            'Meskerem', 'Tikimt', 'Hidar', 'Tahsas', 'Tir', 'Yekatit',
            'Megabit', 'Miazia', 'Ginbot', 'Sene', 'Hamle', 'Nehase', 'Pagume'
        ],
        // 0 = Sunday .. 6 = Saturday (matching EthiopianCalendar::pickerConfig())
        weekdaysShort: ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'],
        weekdays: ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
        labels: {
            eyebrow: 'Ethiopian Calendar',
            selectDate: 'Select a date',
            dialogLabel: 'Choose an Ethiopian calendar date',
            prevMonth: 'Previous month',
            nextMonth: 'Next month',
            monthLabel: 'Month',
            yearLabel: 'Year',
            today: 'Today',
            clear: 'Clear',
            close: 'Close',
            pagumeCommon: 'Pagume · 5 days',
            pagumeLeap: 'Pagume · 6 days (leap year)',
            invalidHint: 'Enter date as DD/MM/YYYY (Ethiopian calendar).'
        }
    };

    var activePicker = null;
    var sharedBackdrop = null;
    var idCounter = 0;

    function mod(n, m) {
        return ((n % m) + m) % m;
    }

    function isLeapYear(year) {
        return mod(year, 4) === 3;
    }

    function daysInMonth(year, month) {
        if (month === 13) {
            return isLeapYear(year) ? 6 : 5;
        }
        return (month >= 1 && month <= 12) ? 30 : 0;
    }

    /**
     * Returns weekday as 0 = Sunday .. 6 = Saturday, matching kenat-php Utils::getWeekday().
     */
    function getWeekday(year, month, day) {
        var totalDays =
            365 * (year - EPOCH_YEAR) +
            Math.floor(year / 4) -
            Math.floor(EPOCH_YEAR / 4) +
            (month - 1) * 30 +
            (day - 1);
        var jdn = EPOCH_JDN + totalDays;
        return mod(jdn + 1, 7);
    }

    function pad2(n) {
        return n < 10 ? '0' + n : String(n);
    }

    function formatIso(d) {
        return pad2(d.day) + '/' + pad2(d.month) + '/' + String(d.year).padStart(4, '0');
    }

    function isValidDate(year, month, day, cfg) {
        if (!Number.isInteger(year) || !Number.isInteger(month) || !Number.isInteger(day)) {
            return false;
        }
        if (year < cfg.minYear || year > cfg.maxYear) {
            return false;
        }
        if (month < 1 || month > 13) {
            return false;
        }
        var maxDay = daysInMonth(year, month);
        return day >= 1 && day <= maxDay;
    }

    function parseInput(raw, cfg) {
        if (typeof raw !== 'string') {
            return null;
        }
        var clean = raw.trim().replace(/\s*(?:E\.?\s*C\.?|ዓ\.?\s*ም\.?)$/i, '').trim();
        if (clean === '') {
            return { empty: true, date: null };
        }
        var m = clean.match(/^(\d{1,2})[\/\-](\d{1,2})[\/\-](\d{4})$/);
        var day;
        var month;
        var year;
        if (m) {
            day = parseInt(m[1], 10);
            month = parseInt(m[2], 10);
            year = parseInt(m[3], 10);
        } else {
            var iso = clean.match(/^(\d{4})-(\d{1,2})-(\d{1,2})$/);
            if (!iso) {
                return { empty: false, date: null };
            }
            year = parseInt(iso[1], 10);
            month = parseInt(iso[2], 10);
            day = parseInt(iso[3], 10);
        }
        if (!isValidDate(year, month, day, cfg)) {
            return { empty: false, date: null };
        }
        return { empty: false, date: { year: year, month: month, day: day } };
    }

    function sameDate(a, b) {
        return Boolean(a && b && a.year === b.year && a.month === b.month && a.day === b.day);
    }

    function addDays(date, delta, cfg) {
        var y = date.year;
        var m = date.month;
        var d = date.day + delta;
        while (d > daysInMonth(y, m)) {
            d -= daysInMonth(y, m);
            m += 1;
            if (m > 13) {
                m = 1;
                y += 1;
            }
        }
        while (d < 1) {
            m -= 1;
            if (m < 1) {
                m = 13;
                y -= 1;
            }
            d += daysInMonth(y, m);
        }
        if (y < cfg.minYear) {
            return { year: cfg.minYear, month: 1, day: 1 };
        }
        if (y > cfg.maxYear) {
            return { year: cfg.maxYear, month: 13, day: daysInMonth(cfg.maxYear, 13) };
        }
        return { year: y, month: m, day: d };
    }

    function shiftMonth(year, month, delta, cfg) {
        var total = (year * 13 + (month - 1)) + delta;
        var minTotal = cfg.minYear * 13;
        var maxTotal = cfg.maxYear * 13 + 12;
        if (total < minTotal) {
            total = minTotal;
        } else if (total > maxTotal) {
            total = maxTotal;
        }
        return {
            year: Math.floor(total / 13),
            month: mod(total, 13) + 1
        };
    }

    function formatLong(date, cfg) {
        var wdSun0 = getWeekday(date.year, date.month, date.day);
        var wdName = cfg.weekdays[wdSun0] || '';
        var monthName = cfg.months[date.month - 1] || String(date.month);
        var yStr = String(date.year).padStart(4, '0');
        if (cfg.locale === 'am') {
            return wdName + '፣ ' + monthName + ' ' + date.day + ' ቀን ' + yStr + ' ' + cfg.era;
        }
        return wdName + ', ' + monthName + ' ' + date.day + ', ' + yStr + ' ' + cfg.era;
    }

    function formatReadout(date, cfg) {
        var wdSun0 = getWeekday(date.year, date.month, date.day);
        var wdName = cfg.weekdaysShort[wdSun0] || '';
        var monthName = cfg.months[date.month - 1] || String(date.month);
        if (cfg.locale === 'am') {
            return wdName + '፣ ' + monthName + ' ' + date.day + ' ቀን ' + date.year;
        }
        return wdName + ', ' + monthName + ' ' + date.day + ', ' + date.year;
    }

    function formatAriaDate(date, cfg) {
        return formatLong(date, cfg);
    }

    function el(tag, className, text) {
        var node = document.createElement(tag);
        if (className) {
            node.className = className;
        }
        if (typeof text === 'string') {
            node.textContent = text;
        }
        return node;
    }

    function loadConfig() {
        var node = document.getElementById('qdp-locale-config');
        if (!node) {
            return DEFAULT_CONFIG;
        }
        var raw = node.getAttribute('data-config') || node.textContent || '';
        if (!raw) {
            return DEFAULT_CONFIG;
        }
        try {
            var parsed = JSON.parse(raw);
            if (!parsed || typeof parsed !== 'object') {
                return DEFAULT_CONFIG;
            }
            var minYear = Number.isInteger(parsed.minYear) ? parsed.minYear : 1900;
            var maxYear = Number.isInteger(parsed.maxYear) ? parsed.maxYear : 2090;
            var todayObj = DEFAULT_CONFIG.today;
            if (typeof parsed.today === 'string') {
                var tp = parseInput(parsed.today, { minYear: minYear, maxYear: maxYear });
                if (tp && tp.date) {
                    todayObj = tp.date;
                }
            } else if (parsed.today && Number.isInteger(parsed.today.year)) {
                todayObj = parsed.today;
            }
            return {
                locale: parsed.locale === 'am' ? 'am' : 'en',
                era: typeof parsed.era === 'string' ? parsed.era : DEFAULT_CONFIG.era,
                weekStart: Number.isInteger(parsed.weekStart) ? parsed.weekStart : 1,
                minYear: minYear,
                maxYear: maxYear,
                today: todayObj,
                months: Array.isArray(parsed.months) && parsed.months.length === 13 ? parsed.months : DEFAULT_CONFIG.months,
                weekdaysShort: Array.isArray(parsed.weekdaysShort) && parsed.weekdaysShort.length === 7 ? parsed.weekdaysShort : DEFAULT_CONFIG.weekdaysShort,
                weekdays: Array.isArray(parsed.weekdays) && parsed.weekdays.length === 7 ? parsed.weekdays : DEFAULT_CONFIG.weekdays,
                labels: Object.assign({}, DEFAULT_CONFIG.labels, parsed.labels || {})
            };
        } catch (_err) {
            return DEFAULT_CONFIG;
        }
    }

    function ensureBackdrop() {
        if (sharedBackdrop) {
            return sharedBackdrop;
        }
        sharedBackdrop = el('div', 'qdp-backdrop');
        sharedBackdrop.hidden = true;
        sharedBackdrop.addEventListener('click', function () {
            if (activePicker) {
                activePicker.close(true);
            }
        });
        document.body.appendChild(sharedBackdrop);
        return sharedBackdrop;
    }

    function EthiopianDatePicker(root, cfg) {
        this.root = root;
        this.cfg = cfg;
        this.input = root.querySelector('.qdp-input');
        this.trigger = root.querySelector('.qdp-trigger');
        this.preview = root.querySelector('.qdp-preview');
        if (!this.input || !this.trigger) {
            return;
        }

        this.isRequired = this.input.hasAttribute('required');
        this.isOpen = false;
        this.selected = null;
        this.focused = { year: cfg.today.year, month: cfg.today.month, day: cfg.today.day };
        this.viewYear = cfg.today.year;
        this.viewMonth = cfg.today.month;
        this.dialogId = 'qdp-dialog-' + (++idCounter);

        this.buildPopover();
        this.syncFromInput(false);
        this.bindEvents();
        this.root.setAttribute('data-qdp-ready', '1');
    }

    EthiopianDatePicker.prototype.buildPopover = function () {
        var cfg = this.cfg;
        var labels = cfg.labels;

        var pop = el('div', 'qdp-popover');
        pop.id = this.dialogId;
        pop.setAttribute('role', 'dialog');
        pop.setAttribute('aria-modal', 'false');
        pop.setAttribute('aria-label', labels.dialogLabel);
        pop.hidden = true;

        // Header
        var head = el('div', 'qdp-head');
        var headText = el('div', 'qdp-head-text');
        headText.appendChild(el('span', 'qdp-eyebrow', labels.eyebrow));
        this.readoutEl = el('span', 'qdp-readout is-placeholder', labels.selectDate);
        headText.appendChild(this.readoutEl);
        head.appendChild(headText);

        var closeBtn = el('button', 'qdp-close', '\u00d7');
        closeBtn.type = 'button';
        closeBtn.setAttribute('aria-label', labels.close);
        head.appendChild(closeBtn);
        this.closeBtn = closeBtn;
        pop.appendChild(head);

        // Navigation bar
        var nav = el('div', 'qdp-nav');
        var prevBtn = el('button', 'qdp-nav-btn qdp-prev', '\u2039');
        prevBtn.type = 'button';
        prevBtn.setAttribute('aria-label', labels.prevMonth);
        this.prevBtn = prevBtn;
        nav.appendChild(prevBtn);

        var selects = el('div', 'qdp-selects');
        var monthSel = el('select', 'qdp-select qdp-month-select');
        monthSel.setAttribute('aria-label', labels.monthLabel);
        for (var m = 1; m <= 13; m += 1) {
            var opt = document.createElement('option');
            opt.value = String(m);
            opt.textContent = cfg.months[m - 1];
            monthSel.appendChild(opt);
        }
        this.monthSel = monthSel;
        selects.appendChild(monthSel);

        var yearSel = el('select', 'qdp-select qdp-year-select');
        yearSel.setAttribute('aria-label', labels.yearLabel);
        for (var y = cfg.maxYear; y >= cfg.minYear; y -= 1) {
            var yOpt = document.createElement('option');
            yOpt.value = String(y);
            yOpt.textContent = String(y);
            yearSel.appendChild(yOpt);
        }
        this.yearSel = yearSel;
        selects.appendChild(yearSel);
        nav.appendChild(selects);

        var nextBtn = el('button', 'qdp-nav-btn qdp-next', '\u203a');
        nextBtn.type = 'button';
        nextBtn.setAttribute('aria-label', labels.nextMonth);
        this.nextBtn = nextBtn;
        nav.appendChild(nextBtn);
        pop.appendChild(nav);

        // Body
        var body = el('div', 'qdp-body');
        this.pagumeBanner = el('div', 'qdp-pagume-banner');
        this.pagumeBanner.hidden = true;
        body.appendChild(this.pagumeBanner);

        var weekdaysRow = el('div', 'qdp-weekdays');
        weekdaysRow.setAttribute('role', 'row');
        for (var w = 0; w < 7; w += 1) {
            var sun0 = mod(cfg.weekStart + w, 7);
            var wd = el('span', 'qdp-weekday', cfg.weekdaysShort[sun0]);
            wd.setAttribute('role', 'columnheader');
            wd.setAttribute('aria-label', cfg.weekdays[sun0]);
            weekdaysRow.appendChild(wd);
        }
        body.appendChild(weekdaysRow);

        var grid = el('div', 'qdp-grid');
        grid.setAttribute('role', 'grid');
        grid.setAttribute('aria-label', labels.dialogLabel);
        this.gridEl = grid;
        body.appendChild(grid);
        pop.appendChild(body);

        // Footer
        var foot = el('div', 'qdp-foot');
        var todayBtn = el('button', 'qdp-foot-btn qdp-btn-today', labels.today);
        todayBtn.type = 'button';
        this.todayBtn = todayBtn;
        foot.appendChild(todayBtn);

        if (!this.isRequired) {
            var clearBtn = el('button', 'qdp-foot-btn qdp-btn-clear', labels.clear);
            clearBtn.type = 'button';
            this.clearBtn = clearBtn;
            foot.appendChild(clearBtn);
        } else {
            this.clearBtn = null;
        }
        pop.appendChild(foot);

        this.popover = pop;
        this.trigger.setAttribute('aria-controls', this.dialogId);
        this.root.appendChild(pop);
    };

    EthiopianDatePicker.prototype.bindEvents = function () {
        var self = this;

        this.trigger.addEventListener('click', function () {
            if (self.isOpen) {
                self.close(false);
            } else {
                self.open();
            }
        });

        this.closeBtn.addEventListener('click', function () {
            self.close(true);
        });

        this.prevBtn.addEventListener('click', function () {
            self.stepMonth(-1);
        });

        this.nextBtn.addEventListener('click', function () {
            self.stepMonth(1);
        });

        this.monthSel.addEventListener('change', function () {
            var m = parseInt(self.monthSel.value, 10);
            if (m >= 1 && m <= 13) {
                self.viewMonth = m;
                self.clampFocused();
                self.renderGrid(false);
            }
        });

        this.yearSel.addEventListener('change', function () {
            var y = parseInt(self.yearSel.value, 10);
            if (y >= self.cfg.minYear && y <= self.cfg.maxYear) {
                self.viewYear = y;
                self.clampFocused();
                self.renderGrid(false);
            }
        });

        this.todayBtn.addEventListener('click', function () {
            var t = self.cfg.today;
            self.commitDate({ year: t.year, month: t.month, day: t.day }, true);
        });

        if (this.clearBtn) {
            this.clearBtn.addEventListener('click', function () {
                self.clearDate(true);
            });
        }

        this.gridEl.addEventListener('click', function (ev) {
            var btn = ev.target && ev.target.closest ? ev.target.closest('.qdp-day') : null;
            if (!btn) {
                return;
            }
            var day = parseInt(btn.getAttribute('data-day') || '', 10);
            if (day >= 1 && day <= daysInMonth(self.viewYear, self.viewMonth)) {
                self.commitDate({ year: self.viewYear, month: self.viewMonth, day: day }, true);
            }
        });

        this.gridEl.addEventListener('keydown', function (ev) {
            self.handleGridKeydown(ev);
        });

        this.popover.addEventListener('keydown', function (ev) {
            if (ev.key === 'Escape') {
                ev.preventDefault();
                ev.stopPropagation();
                self.close(true);
            }
        });

        this.input.addEventListener('input', function () {
            self.syncFromInput(false);
        });

        this.input.addEventListener('blur', function () {
            self.syncFromInput(true);
        });

        this.input.addEventListener('keydown', function (ev) {
            if ((ev.altKey && ev.key === 'ArrowDown') || ev.key === 'F4') {
                ev.preventDefault();
                self.open();
            } else if (ev.key === 'Escape' && self.isOpen) {
                ev.preventDefault();
                self.close(false);
            }
        });
    };

    EthiopianDatePicker.prototype.handleGridKeydown = function (ev) {
        var key = ev.key;
        var next = null;
        if (key === 'ArrowLeft') {
            next = addDays(this.focused, -1, this.cfg);
        } else if (key === 'ArrowRight') {
            next = addDays(this.focused, 1, this.cfg);
        } else if (key === 'ArrowUp') {
            next = addDays(this.focused, -7, this.cfg);
        } else if (key === 'ArrowDown') {
            next = addDays(this.focused, 7, this.cfg);
        } else if (key === 'Home') {
            next = { year: this.viewYear, month: this.viewMonth, day: 1 };
        } else if (key === 'End') {
            next = { year: this.viewYear, month: this.viewMonth, day: daysInMonth(this.viewYear, this.viewMonth) };
        } else if (key === 'PageUp') {
            var deltaUp = ev.shiftKey ? -13 : -1;
            var shiftedUp = shiftMonth(this.viewYear, this.viewMonth, deltaUp, this.cfg);
            next = {
                year: shiftedUp.year,
                month: shiftedUp.month,
                day: Math.min(this.focused.day, daysInMonth(shiftedUp.year, shiftedUp.month))
            };
        } else if (key === 'PageDown') {
            var deltaDn = ev.shiftKey ? 13 : 1;
            var shiftedDn = shiftMonth(this.viewYear, this.viewMonth, deltaDn, this.cfg);
            next = {
                year: shiftedDn.year,
                month: shiftedDn.month,
                day: Math.min(this.focused.day, daysInMonth(shiftedDn.year, shiftedDn.month))
            };
        } else if (key === 't' || key === 'T') {
            ev.preventDefault();
            var t = this.cfg.today;
            this.commitDate({ year: t.year, month: t.month, day: t.day }, true);
            return;
        } else if (key === 'Enter' || key === ' ') {
            ev.preventDefault();
            this.commitDate({ year: this.focused.year, month: this.focused.month, day: this.focused.day }, true);
            return;
        } else {
            return;
        }

        ev.preventDefault();
        this.focused = next;
        this.viewYear = next.year;
        this.viewMonth = next.month;
        this.renderGrid(true);
    };

    EthiopianDatePicker.prototype.stepMonth = function (delta) {
        var next = shiftMonth(this.viewYear, this.viewMonth, delta, this.cfg);
        this.viewYear = next.year;
        this.viewMonth = next.month;
        this.clampFocused();
        this.renderGrid(false);
    };

    EthiopianDatePicker.prototype.clampFocused = function () {
        var maxDay = daysInMonth(this.viewYear, this.viewMonth);
        this.focused = {
            year: this.viewYear,
            month: this.viewMonth,
            day: Math.min(Math.max(1, this.focused.day), maxDay)
        };
    };

    EthiopianDatePicker.prototype.syncFromInput = function (normalize) {
        var parsed = parseInput(this.input.value, this.cfg);
        if (!parsed || parsed.empty) {
            this.selected = null;
            this.root.classList.remove('is-invalid');
            this.updatePreview(null, false);
        } else if (parsed.date) {
            this.selected = parsed.date;
            this.viewYear = parsed.date.year;
            this.viewMonth = parsed.date.month;
            this.focused = { year: parsed.date.year, month: parsed.date.month, day: parsed.date.day };
            this.root.classList.remove('is-invalid');
            if (normalize) {
                var formatted = formatIso(parsed.date);
                if (this.input.value !== formatted) {
                    this.input.value = formatted;
                }
            }
            this.updatePreview(parsed.date, false);
        } else {
            this.selected = null;
            this.root.classList.toggle('is-invalid', normalize);
            this.updatePreview(null, normalize);
        }
        this.updateReadout();
        if (this.isOpen) {
            this.renderGrid(false);
        }
    };

    EthiopianDatePicker.prototype.updatePreview = function (date, showError) {
        if (showError && !date) {
            this.input.setAttribute('aria-invalid', 'true');
        } else {
            this.input.removeAttribute('aria-invalid');
        }
        if (!this.preview) {
            return;
        }
        if (date) {
            this.preview.textContent = formatLong(date, this.cfg);
            this.preview.classList.remove('is-error');
            this.preview.hidden = false;
        } else if (showError) {
            this.preview.textContent = this.cfg.labels.invalidHint;
            this.preview.classList.add('is-error');
            this.preview.hidden = false;
        } else {
            this.preview.textContent = '';
            this.preview.classList.remove('is-error');
            this.preview.hidden = true;
        }
    };

    EthiopianDatePicker.prototype.updateReadout = function () {
        if (this.selected) {
            this.readoutEl.textContent = formatReadout(this.selected, this.cfg);
            this.readoutEl.classList.remove('is-placeholder');
        } else {
            this.readoutEl.textContent = this.cfg.labels.selectDate;
            this.readoutEl.classList.add('is-placeholder');
        }
    };

    EthiopianDatePicker.prototype.commitDate = function (date, closeAfter) {
        this.selected = { year: date.year, month: date.month, day: date.day };
        this.focused = { year: date.year, month: date.month, day: date.day };
        this.viewYear = date.year;
        this.viewMonth = date.month;
        this.input.value = formatIso(date);
        this.root.classList.remove('is-invalid');
        this.updatePreview(date, false);
        this.updateReadout();
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        if (closeAfter) {
            this.close(false);
            this.input.focus();
        } else {
            this.renderGrid(false);
        }
    };

    EthiopianDatePicker.prototype.clearDate = function (closeAfter) {
        if (this.isRequired) {
            return;
        }
        this.selected = null;
        this.input.value = '';
        this.root.classList.remove('is-invalid');
        this.updatePreview(null, false);
        this.updateReadout();
        this.input.dispatchEvent(new Event('change', { bubbles: true }));
        if (closeAfter) {
            this.close(false);
            this.input.focus();
        } else {
            this.renderGrid(false);
        }
    };

    EthiopianDatePicker.prototype.renderGrid = function (focusActiveDay) {
        var cfg = this.cfg;
        var y = this.viewYear;
        var m = this.viewMonth;
        var totalDays = daysInMonth(y, m);
        var isPagume = m === 13;

        this.monthSel.value = String(m);
        this.yearSel.value = String(y);
        this.prevBtn.disabled = (y === cfg.minYear && m === 1);
        this.nextBtn.disabled = (y === cfg.maxYear && m === 13);

        if (isPagume) {
            this.pagumeBanner.textContent = isLeapYear(y) ? cfg.labels.pagumeLeap : cfg.labels.pagumeCommon;
            this.pagumeBanner.hidden = false;
        } else {
            this.pagumeBanner.hidden = true;
        }

        // Clear existing cells safely (no innerHTML).
        var frag = document.createDocumentFragment();
        var firstWeekdaySun0 = getWeekday(y, m, 1);
        var leadingBlanks = mod(firstWeekdaySun0 - cfg.weekStart, 7);

        for (var i = 0; i < leadingBlanks; i += 1) {
            var spacer = el('span', 'qdp-spacer');
            spacer.setAttribute('aria-hidden', 'true');
            frag.appendChild(spacer);
        }

        var dayToFocus = null;
        for (var d = 1; d <= totalDays; d += 1) {
            var cellDate = { year: y, month: m, day: d };
            var isSelected = sameDate(cellDate, this.selected);
            var isToday = sameDate(cellDate, cfg.today);
            var isFocused = sameDate(cellDate, this.focused);
            if (!isFocused && d === 1 && (this.focused.year !== y || this.focused.month !== m)) {
                isFocused = true;
            }

            var btn = el('button', 'qdp-day', String(d));
            btn.type = 'button';
            btn.setAttribute('role', 'gridcell');
            btn.setAttribute('data-day', String(d));
            btn.setAttribute('aria-label', formatAriaDate(cellDate, cfg));
            btn.setAttribute('aria-selected', isSelected ? 'true' : 'false');
            btn.tabIndex = isFocused ? 0 : -1;

            if (isPagume) {
                btn.classList.add('is-pagume');
            }
            if (isToday) {
                btn.classList.add('is-today');
                btn.setAttribute('aria-current', 'date');
            }
            if (isSelected) {
                btn.classList.add('is-selected');
            }
            if (isFocused) {
                dayToFocus = btn;
            }
            frag.appendChild(btn);
        }

        this.gridEl.replaceChildren(frag);
        this.updateReadout();

        if (focusActiveDay && dayToFocus) {
            dayToFocus.focus();
        }
    };

    EthiopianDatePicker.prototype.positionPopover = function () {
        this.popover.classList.remove('is-above', 'is-end');
        if (window.innerWidth <= 520) {
            return;
        }
        var rootRect = this.root.getBoundingClientRect();
        var popRect = this.popover.getBoundingClientRect();
        var spaceBelow = window.innerHeight - rootRect.bottom;
        var spaceAbove = rootRect.top;
        if (spaceBelow < popRect.height + 12 && spaceAbove >= popRect.height + 12) {
            this.popover.classList.add('is-above');
        }
        if (rootRect.left + popRect.width > window.innerWidth - 12 && rootRect.right - popRect.width >= 12) {
            this.popover.classList.add('is-end');
        }
    };

    EthiopianDatePicker.prototype.open = function () {
        if (activePicker && activePicker !== this) {
            activePicker.close(false);
        }
        var anchor = this.selected || this.cfg.today;
        this.viewYear = Math.min(Math.max(anchor.year, this.cfg.minYear), this.cfg.maxYear);
        this.viewMonth = Math.min(Math.max(anchor.month, 1), 13);
        this.focused = {
            year: this.viewYear,
            month: this.viewMonth,
            day: Math.min(anchor.day, daysInMonth(this.viewYear, this.viewMonth))
        };

        this.isOpen = true;
        this.root.classList.add('is-open');
        this.popover.hidden = false;
        this.trigger.setAttribute('aria-expanded', 'true');
        this.renderGrid(false);
        this.positionPopover();

        if (window.innerWidth <= 520) {
            this.popover.setAttribute('aria-modal', 'true');
            ensureBackdrop().hidden = false;
        } else {
            this.popover.setAttribute('aria-modal', 'false');
        }

        activePicker = this;
        var activeBtn = this.gridEl.querySelector('.qdp-day[tabindex="0"]');
        if (activeBtn) {
            activeBtn.focus();
        }
    };

    EthiopianDatePicker.prototype.close = function (returnFocus) {
        if (!this.isOpen) {
            return;
        }
        this.isOpen = false;
        this.root.classList.remove('is-open');
        this.popover.hidden = true;
        this.popover.setAttribute('aria-modal', 'false');
        this.trigger.setAttribute('aria-expanded', 'false');
        if (sharedBackdrop) {
            sharedBackdrop.hidden = true;
        }
        if (activePicker === this) {
            activePicker = null;
        }
        if (returnFocus) {
            this.trigger.focus();
        }
    };

    function initAll() {
        var nodes = document.querySelectorAll('[data-qdp="ethiopian"]');
        if (!nodes.length) {
            return;
        }
        var cfg = loadConfig();
        for (var i = 0; i < nodes.length; i += 1) {
            if (nodes[i].getAttribute('data-qdp-ready') !== '1') {
                new EthiopianDatePicker(nodes[i], cfg);
            }
        }

        document.addEventListener('mousedown', function (ev) {
            if (!activePicker) {
                return;
            }
            var target = ev.target;
            if (target && !activePicker.root.contains(target) && target !== sharedBackdrop) {
                activePicker.close(false);
            }
        });

        window.addEventListener('resize', function () {
            if (activePicker) {
                if (window.innerWidth <= 520) {
                    activePicker.popover.setAttribute('aria-modal', 'true');
                    ensureBackdrop().hidden = false;
                } else {
                    activePicker.popover.setAttribute('aria-modal', 'false');
                    if (sharedBackdrop) {
                        sharedBackdrop.hidden = true;
                    }
                    activePicker.positionPopover();
                }
            }
        });

        window.addEventListener('scroll', function () {
            if (activePicker && window.innerWidth > 520) {
                activePicker.positionPopover();
            }
        }, true);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initAll);
    } else {
        initAll();
    }
})();
