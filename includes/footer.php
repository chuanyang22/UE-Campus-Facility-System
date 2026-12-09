<?php
/**
 * Master Page: Footer
 * AMCS2194 Mini Project — UE Campus Facility Booking System
 */

declare(strict_types=1);
?>
</main>

<footer class="footer-master">
    <div class="footer-container">
        <div class="footer-info">
            <p><strong>AMCS2194 Mini Project — UE Campus Facility Booking System</strong></p>
            <p>Tunku Abdul Rahman University of Management and Technology (TAR UMT)</p>
            <p>&copy; <?= date('Y') ?> Assignment Team. All rights reserved.</p>
        </div>
        <ul class="footer-modules">
            <?php if (!empty($isAdmin) || !empty($isTechnician)): ?>
                <li><a href="<?= $baseUrl ?>modules/maintenance/index.php"><?= htmlspecialchars(t('footer_maint')) ?></a></li>
            <?php elseif (!empty($isLoggedIn)): ?>
                <li><a href="<?= $baseUrl ?>modules/maintenance/report.php"><?= htmlspecialchars(t('btn_report_defect')) ?></a></li>
            <?php endif; ?>
            <?php if (empty($isTechnician)): ?>
                <li><a href="<?= $baseUrl ?>modules/feedback/index.php"><?= htmlspecialchars(t('footer_fb')) ?></a></li>
            <?php endif; ?>
        </ul>
    </div>
</footer>
    </div><!-- /.app-content -->
</div><!-- /.app-shell -->

<div id="google_translate_element" style="display: none;" aria-hidden="true"></div>

<script>
(function () {
    var gtMap = { en: 'en', zh: 'zh-CN', ms: 'ms' };

    function getCookieLang() {
        var m = document.cookie.match(/(?:^|;\s*)googtrans=([^;]+)/);
        if (!m) return 'en';
        var val = decodeURIComponent(m[1]);
        if (val.indexOf('/zh-CN') !== -1) return 'zh';
        if (val.indexOf('/ms') !== -1) return 'ms';
        return 'en';
    }

    function setGoogTransCookie(targetCode) {
        var expires = targetCode === 'en'
            ? 'Thu, 01 Jan 1970 00:00:00 GMT'
            : new Date(Date.now() + 30 * 86400 * 1000).toUTCString();
        var val = targetCode === 'en' ? '' : '/en/' + targetCode;
        document.cookie = 'googtrans=' + val + '; expires=' + expires + '; path=/';
        if (location.hostname && location.hostname !== 'localhost' && !/^\d+\.\d+\.\d+\.\d+$/.test(location.hostname)) {
            document.cookie = 'googtrans=' + val + '; expires=' + expires + '; path=/; domain=.' + location.hostname;
        }
    }

    window.setUeGoogleLang = function (lang) {
        var target = gtMap[lang] || 'en';
        setGoogTransCookie(target);
        var combo = document.querySelector('#google_translate_element .goog-te-combo');
        if (combo) {
            combo.value = target;
            combo.dispatchEvent(new Event('change'));
            return;
        }
        if (target === 'en') {
            location.reload();
        }
    };

    window.ueGoogleTranslateInit = function () {
        if (!window.google || !google.translate || !google.translate.TranslateElement) return;
        new google.translate.TranslateElement({
            pageLanguage: 'en',
            includedLanguages: 'en,zh-CN,ms',
            autoDisplay: false
        }, 'google_translate_element');
    };

    document.addEventListener('DOMContentLoaded', function () {
        var sel = document.getElementById('ueLangSelect');
        if (sel) {
            sel.value = getCookieLang();
            sel.dispatchEvent(new Event('ue:refresh'));
        }
        var s = document.createElement('script');
        s.src = 'https://translate.google.com/translate_a/element.js?cb=ueGoogleTranslateInit';
        s.async = true;
        document.body.appendChild(s);
    });
})();
</script>

<script>
window.UE_I18N = <?= json_encode(I18n::getClientConfig(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) ?>;

function toggleUeSidebar() {
    var root = document.documentElement;
    var isCollapsed = root.classList.toggle('sidebar-collapsed-init');
    localStorage.setItem('ue_sidebar_collapsed', isCollapsed ? '1' : '0');
}
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('#appSidebar .sidebar-link').forEach(function (link) {
        link.addEventListener('click', function () {
            document.documentElement.classList.add('sidebar-collapsed-init');
            localStorage.setItem('ue_sidebar_collapsed', '1');
        });
    });
});
function updateSidebarScrollPos() {
    var sidebar = document.getElementById('appSidebar');
    if (!sidebar) return;
    var nav = document.querySelector('.navbar-top');
    var navBottom = nav ? nav.getBoundingClientRect().bottom : 0;
    var targetTop = Math.max(14, Math.round(navBottom + 12));
    sidebar.style.top = targetTop + 'px';

    if (navBottom <= 0) {
        document.documentElement.classList.add('page-scrolled');
    } else {
        document.documentElement.classList.remove('page-scrolled');
    }
}
window.addEventListener('scroll', updateSidebarScrollPos, { passive: true });
window.addEventListener('resize', updateSidebarScrollPos);
document.addEventListener('DOMContentLoaded', updateSidebarScrollPos);
function updateThemeBtnIcon() {
    var btn = document.getElementById('themeToggleBtn');
    if (!btn) return;
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    btn.textContent = isDark ? '☀️' : '🌙';
}
function toggleUeTheme() {
    var isDark = document.documentElement.getAttribute('data-theme') === 'dark';
    if (isDark) {
        document.documentElement.removeAttribute('data-theme');
        localStorage.setItem('ue_theme', 'light');
    } else {
        document.documentElement.setAttribute('data-theme', 'dark');
        localStorage.setItem('ue_theme', 'dark');
    }
    updateThemeBtnIcon();
}
document.addEventListener('DOMContentLoaded', updateThemeBtnIcon);

function initUeToast(toastEl) {
    if (!toastEl || toastEl.dataset.toastInit === '1') return;
    toastEl.dataset.toastInit = '1';

    var msgEl = toastEl.querySelector('.ue-toast-msg');
    var barEl = toastEl.querySelector('.ue-toast-progress');
    var closeBtn = toastEl.querySelector('.ue-toast-close');
    var msgLen = msgEl ? (msgEl.textContent || '').trim().length : 0;
    var duration = Math.max(5000, 3000 + msgLen * 50);

    var closed = false;
    var timerId = null;

    function closeToast() {
        if (closed) return;
        closed = true;
        if (timerId) clearTimeout(timerId);
        toastEl.classList.add('is-closing');
        setTimeout(function () {
            if (toastEl.parentNode) toastEl.parentNode.removeChild(toastEl);
        }, 260);
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', closeToast);
    }

    if (barEl) {
        requestAnimationFrame(function () {
            requestAnimationFrame(function () {
                barEl.style.transition = 'width ' + duration + 'ms linear';
                barEl.style.width = '0%';
            });
        });
    }

    timerId = setTimeout(closeToast, duration);
}

document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('#ueToastContainer .ue-toast').forEach(initUeToast);
    initUeCustomSelects();
    initUeCustomDates();
});

function initUeCustomSelects() {
    document.querySelectorAll('select.form-select, select.nav-select-compact').forEach(function (sel) {
        if (sel.dataset.ueEnhanced === '1') return;
        sel.dataset.ueEnhanced = '1';

        var isCompact = sel.classList.contains('nav-select-compact');
        var wrap = document.createElement('div');
        wrap.className = 'ue-select-wrap' + (isCompact ? ' is-compact' : '');

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ue-select-btn';

        var lbl = document.createElement('span');
        lbl.style.overflow = 'hidden';
        lbl.style.textOverflow = 'ellipsis';
        lbl.style.whiteSpace = 'nowrap';

        var caret = document.createElement('span');
        caret.className = 'ue-select-caret';
        caret.innerHTML = '&#9662;';

        btn.appendChild(lbl);
        btn.appendChild(caret);

        var menu = document.createElement('div');
        menu.className = 'ue-select-menu';

        function syncFromSelect() {
            var opt = sel.options[sel.selectedIndex];
            lbl.textContent = opt ? opt.text : '';
            menu.querySelectorAll('.ue-select-item').forEach(function (item) {
                item.classList.toggle('is-active', item.dataset.val === sel.value);
            });
        }

        function buildOptions() {
            menu.innerHTML = '';
            Array.prototype.forEach.call(sel.options, function (opt) {
                var item = document.createElement('button');
                item.type = 'button';
                item.className = 'ue-select-item' + (opt.value === sel.value ? ' is-active' : '');
                item.dataset.val = opt.value;
                item.textContent = opt.text;
                if (opt.hidden) {
                    item.style.display = 'none';
                }
                if (opt.disabled) {
                    item.disabled = true;
                    item.style.opacity = '0.5';
                    item.style.cursor = 'not-allowed';
                }
                item.addEventListener('click', function (e) {
                    e.stopPropagation();
                    if (sel.value !== opt.value) {
                        sel.value = opt.value;
                        sel.dispatchEvent(new Event('change', { bubbles: true }));
                    }
                    syncFromSelect();
                    wrap.classList.remove('is-open');
                });
                menu.appendChild(item);
            });
            syncFromSelect();
        }

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = !wrap.classList.contains('is-open');
            document.querySelectorAll('.ue-select-wrap.is-open').forEach(function (w) {
                w.classList.remove('is-open');
            });
            if (willOpen) {
                syncFromSelect();
                wrap.classList.add('is-open');
            }
        });

        sel.addEventListener('change', syncFromSelect);
        sel.addEventListener('ue:refresh', function () {
            buildOptions();
            syncFromSelect();
        });
        sel.style.display = 'none';
        sel.parentNode.insertBefore(wrap, sel.nextSibling);
        wrap.appendChild(btn);
        wrap.appendChild(menu);
        buildOptions();
    });

    document.addEventListener('click', function () {
        document.querySelectorAll('.ue-select-wrap.is-open, .ue-date-wrap.is-open').forEach(function (w) {
            w.classList.remove('is-open');
        });
    });
}

function initUeCustomDates() {
    var calCfg = (window.UE_I18N && window.UE_I18N.calendar) ? window.UE_I18N.calendar : null;
    var months = (calCfg && calCfg.months) ? calCfg.months : ['January', 'February', 'March', 'April', 'May', 'June', 'July', 'August', 'September', 'October', 'November', 'December'];
    var monthsShort = (calCfg && calCfg.monthsShort) ? calCfg.monthsShort : months.map(function (m) { return m.slice(0, 3); });
    var weekdays = (calCfg && calCfg.weekdays) ? calCfg.weekdays : ['Su', 'Mo', 'Tu', 'We', 'Th', 'Fr', 'Sa'];
    var lblSelectDate = (calCfg && calCfg.selectDate) ? calCfg.selectDate : 'Select date';
    var lblClear = (calCfg && calCfg.clear) ? calCfg.clear : 'Clear';
    var lblToday = (calCfg && calCfg.today) ? calCfg.today : 'Today';

    document.querySelectorAll('input[type="date"].form-control').forEach(function (inp) {
        if (inp.dataset.ueDateEnhanced === '1') return;
        inp.dataset.ueDateEnhanced = '1';

        var wrap = document.createElement('div');
        wrap.className = 'ue-date-wrap';

        var btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'ue-date-btn';

        var lbl = document.createElement('span');
        var icon = document.createElement('span');
        icon.innerHTML = '&#128197;';
        icon.style.opacity = '0.75';
        btn.appendChild(lbl);
        btn.appendChild(icon);

        var popup = document.createElement('div');
        popup.className = 'ue-date-popup';

        var now = new Date();
        var todayYMD = now.getFullYear() + '-' + String(now.getMonth() + 1).padStart(2, '0') + '-' + String(now.getDate()).padStart(2, '0');
        var viewYear = now.getFullYear();
        var viewMonth = now.getMonth();
        var viewMode = 'days'; // 'days' | 'months' | 'years'
        var yearPageStart = Math.floor(viewYear / 12) * 12;

        function formatDisplay(ymd) {
            if (!ymd) return lblSelectDate;
            var p = ymd.split('-');
            if (p.length !== 3) return ymd;
            return p[2] + ' ' + monthsShort[parseInt(p[1], 10) - 1] + ' ' + p[0];
        }

        function syncLabel() {
            var val = inp.value || '';
            lbl.textContent = formatDisplay(val);
            btn.classList.toggle('is-placeholder', !val);
        }

        function setDateValue(ymd) {
            inp.value = ymd;
            syncLabel();
            inp.dispatchEvent(new Event('input', { bubbles: true }));
            inp.dispatchEvent(new Event('change', { bubbles: true }));
        }

        function renderCal() {
            popup.innerHTML = '';

            var header = document.createElement('div');
            header.className = 'ue-date-header';

            var prevBtn = document.createElement('button');
            prevBtn.type = 'button';
            prevBtn.className = 'ue-date-nav-btn';
            prevBtn.innerHTML = '&lsaquo;';
            prevBtn.onclick = function (e) {
                e.stopPropagation();
                if (viewMode === 'days') {
                    viewMonth--;
                    if (viewMonth < 0) { viewMonth = 11; viewYear--; }
                } else if (viewMode === 'months') {
                    viewYear--;
                } else {
                    yearPageStart -= 12;
                }
                renderCal();
            };

            var mLabel = document.createElement('div');
            mLabel.className = 'ue-date-month-label';

            if (viewMode === 'days') {
                var mBtn = document.createElement('button');
                mBtn.type = 'button';
                mBtn.className = 'ue-date-title-btn';
                mBtn.textContent = months[viewMonth];
                mBtn.onclick = function (e) {
                    e.stopPropagation();
                    viewMode = 'months';
                    renderCal();
                };

                var yBtn = document.createElement('button');
                yBtn.type = 'button';
                yBtn.className = 'ue-date-title-btn';
                yBtn.textContent = String(viewYear);
                yBtn.onclick = function (e) {
                    e.stopPropagation();
                    yearPageStart = Math.floor(viewYear / 12) * 12;
                    viewMode = 'years';
                    renderCal();
                };

                mLabel.appendChild(mBtn);
                mLabel.appendChild(yBtn);
            } else if (viewMode === 'months') {
                var yOnlyBtn = document.createElement('button');
                yOnlyBtn.type = 'button';
                yOnlyBtn.className = 'ue-date-title-btn';
                yOnlyBtn.textContent = String(viewYear);
                yOnlyBtn.onclick = function (e) {
                    e.stopPropagation();
                    yearPageStart = Math.floor(viewYear / 12) * 12;
                    viewMode = 'years';
                    renderCal();
                };
                mLabel.appendChild(yOnlyBtn);
            } else {
                var rangeSpan = document.createElement('span');
                rangeSpan.textContent = yearPageStart + ' – ' + (yearPageStart + 11);
                mLabel.appendChild(rangeSpan);
            }

            var nextBtn = document.createElement('button');
            nextBtn.type = 'button';
            nextBtn.className = 'ue-date-nav-btn';
            nextBtn.innerHTML = '&rsaquo;';
            nextBtn.onclick = function (e) {
                e.stopPropagation();
                if (viewMode === 'days') {
                    viewMonth++;
                    if (viewMonth > 11) { viewMonth = 0; viewYear++; }
                } else if (viewMode === 'months') {
                    viewYear++;
                } else {
                    yearPageStart += 12;
                }
                renderCal();
            };

            header.appendChild(prevBtn);
            header.appendChild(mLabel);
            header.appendChild(nextBtn);
            popup.appendChild(header);

            if (viewMode === 'years') {
                var yGrid = document.createElement('div');
                yGrid.className = 'ue-date-grid-3';
                for (var y = yearPageStart; y < yearPageStart + 12; y++) {
                    (function (yr) {
                        var cell = document.createElement('button');
                        cell.type = 'button';
                        cell.className = 'ue-date-cell-btn' + (yr === viewYear ? ' is-selected' : '');
                        cell.textContent = String(yr);
                        cell.onclick = function (e) {
                            e.stopPropagation();
                            viewYear = yr;
                            viewMode = 'months';
                            renderCal();
                        };
                        yGrid.appendChild(cell);
                    })(y);
                }
                popup.appendChild(yGrid);
            } else if (viewMode === 'months') {
                var mGrid = document.createElement('div');
                mGrid.className = 'ue-date-grid-3';
                months.forEach(function (mName, mIdx) {
                    var cell = document.createElement('button');
                    cell.type = 'button';
                    cell.className = 'ue-date-cell-btn' + (mIdx === viewMonth ? ' is-selected' : '');
                    cell.textContent = monthsShort[mIdx];
                    cell.onclick = function (e) {
                        e.stopPropagation();
                        viewMonth = mIdx;
                        viewMode = 'days';
                        renderCal();
                    };
                    mGrid.appendChild(cell);
                });
                popup.appendChild(mGrid);
            } else {
                var wdRow = document.createElement('div');
                wdRow.className = 'ue-date-weekdays';
                weekdays.forEach(function (w) {
                    var s = document.createElement('span');
                    s.textContent = w;
                    wdRow.appendChild(s);
                });
                popup.appendChild(wdRow);

                var grid = document.createElement('div');
                grid.className = 'ue-date-grid';

                var firstDay = new Date(viewYear, viewMonth, 1).getDay();
                var daysInMonth = new Date(viewYear, viewMonth + 1, 0).getDate();
                var prevMonthDays = new Date(viewYear, viewMonth, 0).getDate();

                for (var i = firstDay - 1; i >= 0; i--) {
                    var dPrev = document.createElement('button');
                    dPrev.type = 'button';
                    dPrev.className = 'ue-date-day is-outside';
                    dPrev.textContent = String(prevMonthDays - i);
                    dPrev.disabled = true;
                    grid.appendChild(dPrev);
                }

                for (var d = 1; d <= daysInMonth; d++) {
                    (function (dayNum) {
                        var ymd = viewYear + '-' + String(viewMonth + 1).padStart(2, '0') + '-' + String(dayNum).padStart(2, '0');
                        var dBtn = document.createElement('button');
                        dBtn.type = 'button';
                        dBtn.className = 'ue-date-day';
                        if (ymd === todayYMD) dBtn.classList.add('is-today');
                        if (inp.value === ymd) dBtn.classList.add('is-selected');
                        dBtn.textContent = String(dayNum);
                        dBtn.onclick = function (e) {
                            e.stopPropagation();
                            setDateValue(ymd);
                            wrap.classList.remove('is-open');
                        };
                        grid.appendChild(dBtn);
                    })(d);
                }

                popup.appendChild(grid);
            }

            var footer = document.createElement('div');
            footer.className = 'ue-date-footer';

            var clrBtn = document.createElement('button');
            clrBtn.type = 'button';
            clrBtn.className = 'ue-date-foot-btn';
            clrBtn.textContent = lblClear;
            clrBtn.onclick = function (e) {
                e.stopPropagation();
                setDateValue('');
                wrap.classList.remove('is-open');
            };

            var tdBtn = document.createElement('button');
            tdBtn.type = 'button';
            tdBtn.className = 'ue-date-foot-btn';
            tdBtn.textContent = lblToday;
            tdBtn.onclick = function (e) {
                e.stopPropagation();
                viewYear = now.getFullYear();
                viewMonth = now.getMonth();
                viewMode = 'days';
                setDateValue(todayYMD);
                wrap.classList.remove('is-open');
            };

            footer.appendChild(clrBtn);
            footer.appendChild(tdBtn);
            popup.appendChild(footer);
        }

        btn.addEventListener('click', function (e) {
            e.stopPropagation();
            var willOpen = !wrap.classList.contains('is-open');
            document.querySelectorAll('.ue-select-wrap.is-open, .ue-date-wrap.is-open').forEach(function (w) {
                w.classList.remove('is-open');
            });
            if (willOpen) {
                if (inp.value) {
                    var p = inp.value.split('-');
                    if (p.length === 3) {
                        viewYear = parseInt(p[0], 10);
                        viewMonth = parseInt(p[1], 10) - 1;
                    }
                }
                viewMode = 'days';
                renderCal();
                wrap.classList.add('is-open');
            }
        });

        inp.addEventListener('change', syncLabel);
        inp.style.display = 'none';
        inp.parentNode.insertBefore(wrap, inp.nextSibling);
        wrap.appendChild(btn);
        wrap.appendChild(popup);
        syncLabel();
    });
}
</script>
<script>
(function () {
    var csrfToken = <?= json_encode(AuthService::getCsrfToken()) ?>;
    document.addEventListener('DOMContentLoaded', function () {
        document.querySelectorAll('form').forEach(function (f) {
            if ((f.getAttribute('method') || '').toLowerCase() !== 'post') return;
            if (f.querySelector('input[name="csrf_token"]')) return;
            var i = document.createElement('input');
            i.type = 'hidden'; i.name = 'csrf_token'; i.value = csrfToken;
            f.appendChild(i);
        });
    });
})();
</script>
<script src="<?= $baseUrl ?>assets/js/app.js"></script>
</body>
</html>
