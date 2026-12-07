            </main>
        </div>
    </div>

    <script src="./assets/js/bootstrap.bundle.min.js"></script>
    <script src="./assets/js/admin.js"></script>
    <?php if (($_GET['page'] ?? '') === 'admin-settings'): ?>
        <script src="./assets/js/admin-settings.js"></script>
    <?php endif; ?>
    <script src="./assets/js/flash-toast.js"></script>
</body>
</html>
