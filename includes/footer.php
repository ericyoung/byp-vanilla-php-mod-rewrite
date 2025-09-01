<?php if (isset($_GET['debug'])): ?>
<div class="container">
    <div class="card">
        <div class="card-body">
            <?= htmlspecialchars(print_r($_SESSION, true)) ?>
        </div>
    </div>
</div>
<?php endif; ?>

</div>

<!-- jQuery -->
<script src="https://code.jquery.com/jquery-3.7.1.min.js"></script>

<!-- Bootstrap JS -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
function openPlayer() {
    window.open('<?= BASE_URL ?>/misc/player', 'BYP Selected Songs', 'width=400,height=300');
}
function openFeedbackPopup() {
    const page = encodeURIComponent(window.location.pathname + window.location.search);
    const url = window.location.origin + '/byp/misc/feedback?page=' + page;
    window.open(
        url,
        'feedbackWindow',
        'width=600,height=600,resizable=yes,scrollbars=yes'
    );
}

    // dynamically change skin
    const userSkin = document.getElementById('user_skin');
    if(userSkin) {
        userSkin.addEventListener('change', function() {
            const skin = this.value;

            // Change the CSS link dynamically
            const cssLink = document.querySelector('link[href*="bootswatch"]');
            cssLink.href = `https://cdn.jsdelivr.net/npm/bootswatch@5.3.3/dist/${skin}/bootstrap.min.css`;

            // Optionally: send AJAX to server to save preference
            fetch('save_skin.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'skin=' + encodeURIComponent(skin)
            }).then(r => r.ok ? console.log('Skin updated') : alert('Failed to save skin'));
        });
    }
</script>
</body>
</html>
