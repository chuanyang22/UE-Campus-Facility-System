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
            <li><a href="<?= $baseUrl ?>modules/maintenance/index.php"><?= htmlspecialchars(t('footer_maint')) ?></a></li>
            <li><a href="<?= $baseUrl ?>modules/feedback/index.php"><?= htmlspecialchars(t('footer_fb')) ?></a></li>
        </ul>
    </div>
</footer>
    </div><!-- /.app-content -->
</div><!-- /.app-shell -->

<script>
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
});
</script>
<script src="<?= $baseUrl ?>assets/js/app.js"></script>
</body>
</html>
