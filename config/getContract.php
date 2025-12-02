<?php
header('Content-Type: application/json');

$abiPath = __DIR__ . '/../abi/Voting.json';

if (!file_exists($abiPath)) {
    echo json_encode([
        "error" => "ABI file not found",
        "path" => $abiPath
    ]);
    exit;
}

$abiJson = file_get_contents($abiPath);
$abi = json_decode($abiJson, true);

// Adresse du contrat
$contractAddress = " ";

echo json_encode([
    "address" => $contractAddress,
    "abi" => $abi
]);
