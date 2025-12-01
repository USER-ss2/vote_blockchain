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
$contractAddress = "0xf48Dc7241Fc5c0bd7554BBc161B81A0c7772C2c3";

echo json_encode([
    "address" => $contractAddress,
    "abi" => $abi
]);
