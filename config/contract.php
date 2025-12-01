<?php
// Adresse du contrat déployé
define('CONTRACT_ADDRESS', 'adresse_contrat_here');

// Chemin vers le fichier ABI JSON exporté depuis Remix
define('CONTRACT_ABI_PATH', __DIR__ . '/../abi/Voting.json');

// Charger l’ABI
$abiJson = file_get_contents('/../abi/Voting.json');
define('CONTRACT_ABI', $abiJson);
?>
