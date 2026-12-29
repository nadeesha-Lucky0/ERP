  <!-- Desk Toast Container -->
  <div id="deskToast" class="desk-toast"></div>

  <script src="<?= BASE_PATH ?>/assets/js/qrcode.min.js?v=<?= APP_VERSION ?>"></script>
  <script src="<?= BASE_PATH ?>/assets/js/html5-qrcode.min.js?v=<?= APP_VERSION ?>"></script>
  <script src="<?= BASE_PATH ?>/assets/js/erp-desk.js?v=<?= @filemtime(__DIR__ . '/../../assets/js/erp-desk.js') ?: APP_VERSION ?>"></script>
  <script>
    document.addEventListener('DOMContentLoaded', () => {
      Desk.init('<?= BASE_PATH ?>');
    });
  </script>
</body>
</html>

