        </main>
    </div> <!-- end .main-container -->
</div> <!-- end .wrapper -->

<!-- jQuery (Required for DataTables) -->
<script src="../assets/vendor/jquery/jquery-3.7.1.min.js"></script>

<!-- Bootstrap 5 JS Bundle with Popper -->
<script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>

<!-- DataTables JS -->
<script src="../assets/vendor/datatables/js/dataTables.min.js"></script>
<script src="../assets/vendor/datatables/js/dataTables.bootstrap5.min.js"></script>

<!-- SweetAlert2 for Toast Notifications -->
<script src="../assets/vendor/sweetalert2/sweetalert2.all.min.js"></script>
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
</script>
<?php
if (!empty($_SESSION['show_cp_new_year_2027_modal']) && basename($_SERVER['SCRIPT_NAME']) === 'index.php') {
    $ny_is_customer_portal = true;
    include __DIR__ . '/../../includes/new_year_2027_modal.php';
}
?>
</body>
</html>