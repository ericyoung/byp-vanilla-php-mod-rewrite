<?php
define('IS_POPUP', true);
require_once __DIR__ . '/../../includes/config.php';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>BYP Radio</title>
    <link href="https://cdn.jsdelivr.net/npm/bootswatch@5.3.3/dist/vapor/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.2/css/all.min.css" rel="stylesheet">
</head>
<body class="bg-dark text-white text-center p-3">

<h4 class="mb-3">🎵 BYP Radio</h4>
<p id="popout-song-title"></p>

<audio id="popout-player" controls class="w-100 mb-3"></audio>

<div class="d-flex justify-content-center gap-2">
    <button class="btn btn-outline-primary btn-sm" id="prev-song"><i class="fas fa-backward"></i></button>
    <button class="btn btn-outline-primary btn-sm" id="play-pause"><i class="fas fa-play"></i></button>
    <button class="btn btn-outline-primary btn-sm" id="next-song"><i class="fas fa-forward"></i></button>
</div>

<script>
const base = "<?= rtrim(BASE_URL, '/') ?>/assets/mp3/";
const songs = [
  { title: "Dimensions - Timecop1983",        file: base + encodeURIComponent("Dimensions - Timecop1983.mp3") },
  { title: "Higher - Droid Bishop",           file: base + encodeURIComponent("Higher - Droid Bishop.mp3") },
  { title: "Back to You - Timecop1983",       file: base + encodeURIComponent("Back to You - Timecop1983.mp3") },
  { title: "Love Is An Ocean - The Midnight", file: base + encodeURIComponent("Love Is An Ocean - The Midnight.mp3") }
];

let current = 0;
const player    = document.getElementById('popout-player');
const songTitle = document.getElementById('popout-song-title');
const playPause = document.getElementById('play-pause');

function loadSong(i) {
  const s = songs[i];
  if (!s) return;
  player.pause();
  player.src = s.file;          // set new source
  player.load();                // ensure browser drops the old buffer
  songTitle.textContent = s.title;
  document.title = 'BYP Radio — ' + s.title;
  player.play().then(() => {
    playPause.innerHTML = '<i class="fas fa-pause"></i>';
  }).catch(() => {
    // autoplay blocked; leave as play icon
    playPause.innerHTML = '<i class="fas fa-play"></i>';
  });
}

document.getElementById('prev-song').onclick = () => { current = (current - 1 + songs.length) % songs.length; loadSong(current); };
document.getElementById('next-song').onclick = () => { current = (current + 1) % songs.length; loadSong(current); };
playPause.onclick = () => {
  if (player.paused) { player.play();  playPause.innerHTML = '<i class="fas fa-pause"></i>'; }
  else               { player.pause(); playPause.innerHTML = '<i class="fas fa-play"></i>'; }
};
player.onended = () => { current = (current + 1) % songs.length; loadSong(current); };

loadSong(current);
</script>


</body>
</html>
