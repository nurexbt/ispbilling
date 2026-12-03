        </main>
    </div> <!-- end .main-container -->
</div> <!-- end .wrapper -->

<!-- jQuery (Required for DataTables) -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<!-- Bootstrap 5 JS Bundle with Popper -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<!-- DataTables JS -->
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.min.js"></script>
<script src="https://cdn.datatables.net/2.1.8/js/dataTables.bootstrap5.min.js"></script>

<!-- SweetAlert2 for Toast Notifications -->
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
<script>
    const Toast = Swal.mixin({
        toast: true,
        position: 'bottom-end',
        showConfirmButton: false,
        timer: 3000,
        timerProgressBar: true
    });

    function showToast(type, message) {
        Toast.fire({
            icon: type,
            title: message
        });
    }

    // Sidebar Toggle Logic
    const sidebar = document.getElementById('sidebar');
    const toggleBtn = document.getElementById('sidebarToggle');
    const closeBtn = document.getElementById('sidebarClose');

    if (toggleBtn) {
        toggleBtn.addEventListener('click', () => {
            sidebar.classList.toggle('show');
        });
    }

    if (closeBtn) {
        closeBtn.addEventListener('click', () => {
            sidebar.classList.remove('show');
        });
    }

    // Light / Dark Theme Toggle
    function syncThemeSwitchUI(theme) {
        var btn = document.getElementById('themeToggleBtn');
        if (!btn) return;
        var isDark = theme === 'dark';
        btn.setAttribute('aria-checked', isDark ? 'true' : 'false');
        var lbl = btn.querySelector('.theme-switch-label');
        if (lbl) lbl.textContent = isDark ? 'Dark' : 'Light';
    }
    var curTheme = document.documentElement.getAttribute('data-bs-theme') || 'light';
    syncThemeSwitchUI(curTheme);
    var themeBtn = document.getElementById('themeToggleBtn');
    if (themeBtn) {
        themeBtn.addEventListener('click', function() {
            var current = document.documentElement.getAttribute('data-bs-theme') === 'dark' ? 'dark' : 'light';
            var next = current === 'dark' ? 'light' : 'dark';
            document.documentElement.setAttribute('data-bs-theme', next);
            try { localStorage.setItem('billsoft_theme', next); } catch (e) {}
            syncThemeSwitchUI(next);
        });
    }
</script>
</body>
</html>