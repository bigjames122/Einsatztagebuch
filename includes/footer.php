    </div>
</div>
<script>
    var hamburgerBtn = document.getElementById('hamburgerBtn');
    var sidebar = document.getElementById('sidebar');
    if (hamburgerBtn && sidebar) {
        hamburgerBtn.addEventListener('click', function () {
            sidebar.classList.toggle('open');
        });
        sidebar.querySelectorAll('a').forEach(function (link) {
            link.addEventListener('click', function () {
                sidebar.classList.remove('open');
            });
        });
    }

    var fahrzeugeToggle = document.getElementById('fahrzeugeNavToggle');
    var fahrzeugeUnter = document.getElementById('fahrzeugeNavUnter');
    if (fahrzeugeToggle && fahrzeugeUnter) {
        fahrzeugeToggle.addEventListener('click', function () {
            var offen = fahrzeugeUnter.style.display !== 'none';
            fahrzeugeUnter.style.display = offen ? 'none' : 'block';
            fahrzeugeToggle.textContent = offen ? '▸' : '▾';
        });
    }

    var managementToggle = document.getElementById('managementNavToggle');
    var managementUnter = document.getElementById('managementNavUnter');
    var managementPfeil = document.getElementById('managementNavPfeil');
    if (managementToggle && managementUnter) {
        managementToggle.addEventListener('click', function () {
            var offen = managementUnter.style.display !== 'none';
            managementUnter.style.display = offen ? 'none' : 'block';
            if (managementPfeil) {
                managementPfeil.textContent = offen ? '▸' : '▾';
            }
        });
    }

    var einstellungenToggle = document.getElementById('einstellungenNavToggle');
    var einstellungenUnter = document.getElementById('einstellungenNavUnter');
    if (einstellungenToggle && einstellungenUnter) {
        einstellungenToggle.addEventListener('click', function () {
            var offen = einstellungenUnter.style.display !== 'none';
            einstellungenUnter.style.display = offen ? 'none' : 'block';
            einstellungenToggle.textContent = offen ? '▸' : '▾';
        });
    }

    var dashboardToggle = document.getElementById('dashboardNavToggle');
    var dashboardUnter = document.getElementById('dashboardNavUnter');
    if (dashboardToggle && dashboardUnter) {
        dashboardToggle.addEventListener('click', function () {
            var offen = dashboardUnter.style.display !== 'none';
            dashboardUnter.style.display = offen ? 'none' : 'block';
            dashboardToggle.textContent = offen ? '▸' : '▾';
        });
    }
</script>
</body>
</html>
