<?php
// Startseite von game.ulrich-imboden.ch -> Spiel.
// Diese Datei EINMAL von Hand nach httpdocs/index.php hochladen (Plesk -> Dateien) und die
// bisherige Startseite (index.html o. ä.) in httpdocs löschen. Sie wird NICHT per Git bereitgestellt,
// weil Plesk nur nach httpdocs/pauer-am-haken deployt.
// Alle anderen Pfade (/pauer-am-haken/…) sind davon nicht betroffen.
header('Location: /pauer-am-haken/', true, 301);
header('Cache-Control: max-age=3600');
