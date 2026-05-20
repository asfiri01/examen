<?php
// Dashboard MVP: la section dashboard existe deja dans index.html et consomme api/stats.php en AJAX.
// Ce fichier donne l'URL demandee par l'enonce sans dupliquer l'interface.
header('Location: index.html#dashboard');
exit;
