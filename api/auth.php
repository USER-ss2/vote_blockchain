<?php
// api/auth.php
header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");
header("Access-Control-Allow-Methods: POST, GET, OPTIONS");
header("Access-Control-Max-Age: 3600");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");

// Gestion de la requête OPTIONS pour CORS
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(200);
    exit();
}

require_once '../config/database.php';

session_start();

$database = new Database();
$db = $database->getConnection();

if ($db === null) {
    http_response_code(503);
    echo json_encode([
        "success" => false, 
        "message" => "Erreur de connexion à la base de données"
    ]);
    exit();
}

$method = $_SERVER['REQUEST_METHOD'];
$request = json_decode(file_get_contents("php://input"));

// Router les actions
if ($method === 'POST' || $method === 'GET') {
    $action = isset($_GET['action']) ? $_GET['action'] : '';
    
    switch($action) {
        case 'login':
            login($db, $request);
            break;
        case 'register':
            register($db, $request);
            break;
        case 'logout':
            logout();
            break;
        case 'check':
            checkAuth();
            break;
        case 'link_wallet':
            linkWallet($db, $request);
            break;
        case 'get_users':
            getUsers($db);
            break;
        case 'get_voters':
            getVoters($db);
            break;
        case 'get_voter_details':
            getVoterDetails($db);
            break;
        case 'get_all_users':
            getAllUsers($db);
            break;
        case 'get_pending_voters':
            getPendingVoters($db);
            break;
        case 'get_approved_voters':
            getApprovedVoters($db);
            break;
        case 'update_voter_status':
            updateVoterStatus($db, $request);
            break;
        case 'get_all_voters':
            getAllVoters($db);
            break;
        default:
            http_response_code(400);
            echo json_encode([
                "success" => false, 
                "message" => "Action non valide"
            ]);
            break;
    }
} else {
    http_response_code(405);
    echo json_encode([
        "success" => false, 
        "message" => "Méthode non autorisée"
    ]);
}

// Fonction de connexion
function login($db, $request) {
    if (!isset($request->username) || !isset($request->password)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Nom d'utilisateur et mot de passe requis"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, password, email, wallet_address, role, is_registered 
                  FROM users WHERE username = :username LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":username", $request->username);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            if (password_verify($request->password, $row['password'])) {
                // Démarrer la session
                $_SESSION['user_id'] = $row['id'];
                $_SESSION['username'] = $row['username'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['wallet_address'] = $row['wallet_address'];
                $_SESSION['logged_in'] = true;
                
                http_response_code(200);
                echo json_encode([
                    "success" => true,
                    "message" => "Connexion réussie",
                    "user" => [
                        "id" => (int)$row['id'],
                        "username" => $row['username'],
                        "email" => $row['email'],
                        "role" => $row['role'],
                        "wallet_address" => $row['wallet_address'],
                        "is_registered" => (bool)$row['is_registered']
                    ]
                ]);
            } else {
                http_response_code(401);
                echo json_encode([
                    "success" => false, 
                    "message" => "Mot de passe incorrect"
                ]);
            }
        } else {
            http_response_code(404);
            echo json_encode([
                "success" => false, 
                "message" => "Utilisateur non trouvé"
            ]);
        }
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction d'inscription
function register($db, $request) {
    if (!isset($request->username) || !isset($request->password) || !isset($request->email)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Tous les champs sont requis"
        ]);
        return;
    }

    // Validation de l'email
    if (!filter_var($request->email, FILTER_VALIDATE_EMAIL)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Format d'email invalide"
        ]);
        return;
    }

    // Validation du mot de passe (minimum 6 caractères)
    if (strlen($request->password) < 6) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Le mot de passe doit contenir au moins 6 caractères"
        ]);
        return;
    }

    try {
        // Vérifier si l'utilisateur existe déjà
        $query = "SELECT id FROM users WHERE username = :username OR email = :email";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":username", $request->username);
        $stmt->bindParam(":email", $request->email);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            http_response_code(409);
            echo json_encode([
                "success" => false, 
                "message" => "Ce nom d'utilisateur ou email existe déjà"
            ]);
            return;
        }

        // Créer le nouvel utilisateur
        $query = "INSERT INTO users (username, password, email, role) 
                  VALUES (:username, :password, :email, 'voter')";
        $stmt = $db->prepare($query);
        
        $username = htmlspecialchars(strip_tags($request->username));
        $email = htmlspecialchars(strip_tags($request->email));
        $password_hash = password_hash($request->password, PASSWORD_BCRYPT);
        
        $stmt->bindParam(":username", $username);
        $stmt->bindParam(":password", $password_hash);
        $stmt->bindParam(":email", $email);

        if ($stmt->execute()) {
            http_response_code(201);
            echo json_encode([
                "success" => true, 
                "message" => "Inscription réussie ! Vous pouvez maintenant vous connecter."
            ]);
        } else {
            http_response_code(503);
            echo json_encode([
                "success" => false, 
                "message" => "Impossible de créer le compte"
            ]);
        }
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction de liaison du wallet
function linkWallet($db, $request) {
    if (!isset($_SESSION['user_id']) || !isset($request->wallet_address)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Session invalide ou adresse wallet manquante"
        ]);
        return;
    }

    // Validation de l'adresse Ethereum
    if (!preg_match('/^0x[a-fA-F0-9]{40}$/', $request->wallet_address)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Format d'adresse Ethereum invalide"
        ]);
        return;
    }

    try {
        // Vérifier si l'utilisateur a déjà un wallet
        $query = "SELECT wallet_address FROM users WHERE id = :user_id";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":user_id", $_SESSION['user_id']);
        $stmt->execute();
        
        if ($stmt->rowCount() > 0) {
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // SI L'UTILISATEUR A DÉJÀ UN WALLET, EMPÊCHER LE CHANGEMENT
            if ($user['wallet_address'] && $user['wallet_address'] !== '') {
                http_response_code(400);
                echo json_encode([
                    "success" => false, 
                    "message" => "Vous avez déjà un wallet lié. Le changement n'est pas autorisé."
                ]);
                return;
            }
        }

        // Vérifier si le wallet n'est pas déjà utilisé
        $query = "SELECT id FROM users WHERE wallet_address = :wallet_address";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":wallet_address", $request->wallet_address);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            http_response_code(409);
            echo json_encode([
                "success" => false, 
                "message" => "Ce wallet est déjà utilisé par un autre utilisateur"
            ]);
            return;
        }

        // Mettre à jour l'adresse wallet
        $query = "UPDATE users SET wallet_address = :wallet_address WHERE id = :user_id";
        $stmt = $db->prepare($query);
        
        $stmt->bindParam(":wallet_address", $request->wallet_address);
        $stmt->bindParam(":user_id", $_SESSION['user_id']);

        if ($stmt->execute()) {
            $_SESSION['wallet_address'] = $request->wallet_address;
            http_response_code(200);
            echo json_encode([
                "success" => true, 
                "message" => "Wallet lié avec succès. Vous ne pourrez plus le changer."
            ]);
        } else {
            http_response_code(503);
            echo json_encode([
                "success" => false, 
                "message" => "Erreur lors de la liaison du wallet"
            ]);
        }
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction de déconnexion
function logout() {
    session_unset();
    session_destroy();
    http_response_code(200);
    echo json_encode([
        "success" => true, 
        "message" => "Déconnexion réussie"
    ]);
}

function getAllVoters($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, role, is_registered, created_at 
                  FROM users WHERE role = 'voter' 
                  ORDER BY 
                    CASE 
                        WHEN wallet_address IS NULL OR wallet_address = '' THEN 1 
                        ELSE 0 
                    END,
                    username ASC";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "voters" => $voters,
            "count" => count($voters)
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}
// Fonction de vérification de l'authentification
function checkAuth() {
    if (isset($_SESSION['logged_in']) && $_SESSION['logged_in'] === true) {
        http_response_code(200);
        echo json_encode([
            "success" => true,
            "authenticated" => true,
            "user" => [
                "id" => $_SESSION['user_id'],
                "username" => $_SESSION['username'],
                "role" => $_SESSION['role'],
                "wallet_address" => $_SESSION['wallet_address']
            ]
        ]);
    } else {
        http_response_code(200);
        echo json_encode([
            "success" => true, 
            "authenticated" => false
        ]);
    }
}

// Fonction pour obtenir tous les utilisateurs (admin seulement)
function getUsers($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, role, is_registered, created_at 
                  FROM users ORDER BY created_at DESC";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "users" => $users
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour obtenir les votants (admin seulement)
function getVoters($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, is_registered 
                  FROM users WHERE role = 'voter' ORDER BY username ASC";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "voters" => $voters
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour récupérer les détails d'un votant par son adresse wallet
function getVoterDetails($db) {
    if (!isset($_GET['address'])) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Adresse wallet requise"
        ]);
        return;
    }

    $address = $_GET['address'];

    try {
        $query = "SELECT id, username, email, wallet_address, role, is_registered, created_at 
                  FROM users WHERE wallet_address = :address LIMIT 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":address", $address);
        $stmt->execute();

        if ($stmt->rowCount() > 0) {
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            
            http_response_code(200);
            echo json_encode([
                "success" => true,
                "voter" => [
                    "id" => (int)$row['id'],
                    "username" => $row['username'],
                    "email" => $row['email'],
                    "wallet_address" => $row['wallet_address'],
                    "role" => $row['role'],
                    "is_registered" => (bool)$row['is_registered'],
                    "created_at" => $row['created_at']
                ]
            ]);
        } else {
            http_response_code(404);
            echo json_encode([
                "success" => false, 
                "message" => "Votant non trouvé"
            ]);
        }
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour obtenir tous les utilisateurs (admin seulement)
function getAllUsers($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, role, is_registered, created_at 
                  FROM users ORDER BY role, username";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "users" => $users,
            "count" => count($users)
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour obtenir les votants en attente de validation
function getPendingVoters($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, is_registered, created_at 
                  FROM users WHERE role = 'voter' AND is_registered = 0 
                  ORDER BY created_at DESC";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "voters" => $voters,
            "count" => count($voters)
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour obtenir les votants approuvés
function getApprovedVoters($db) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    try {
        $query = "SELECT id, username, email, wallet_address, is_registered, created_at 
                  FROM users WHERE role = 'voter' AND is_registered = 1 
                  ORDER BY username ASC";
        $stmt = $db->prepare($query);
        $stmt->execute();

        $voters = $stmt->fetchAll(PDO::FETCH_ASSOC);

        http_response_code(200);
        echo json_encode([
            "success" => true,
            "voters" => $voters,
            "count" => count($voters)
        ]);
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}

// Fonction pour mettre à jour le statut d'un votant (admin seulement)
function updateVoterStatus($db, $request) {
    if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode([
            "success" => false, 
            "message" => "Accès refusé"
        ]);
        return;
    }

    if (!isset($request->voter_id) || !isset($request->status)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "ID du votant et statut requis"
        ]);
        return;
    }

    // Validation du statut
    $valid_statuses = ['approved', 'rejected', 'pending'];
    if (!in_array($request->status, $valid_statuses)) {
        http_response_code(400);
        echo json_encode([
            "success" => false, 
            "message" => "Statut invalide. Options: approved, rejected, pending"
        ]);
        return;
    }

    try {
        // Déterminer la valeur is_registered en fonction du statut
        $is_registered = ($request->status === 'approved') ? 1 : 0;
        
        // Pour le statut 'rejected', on pourrait aussi ajouter un champ spécifique
        // Pour l'instant, nous utilisons seulement is_registered
        
        $query = "UPDATE users SET is_registered = :is_registered WHERE id = :voter_id AND role = 'voter'";
        $stmt = $db->prepare($query);
        $stmt->bindParam(":is_registered", $is_registered, PDO::PARAM_INT);
        $stmt->bindParam(":voter_id", $request->voter_id, PDO::PARAM_INT);

        if ($stmt->execute()) {
            if ($stmt->rowCount() > 0) {
                // Récupérer les infos mises à jour
                $query = "SELECT username, email, wallet_address FROM users WHERE id = :voter_id";
                $stmt = $db->prepare($query);
                $stmt->bindParam(":voter_id", $request->voter_id, PDO::PARAM_INT);
                $stmt->execute();
                $voter = $stmt->fetch(PDO::FETCH_ASSOC);
                
                http_response_code(200);
                echo json_encode([
                    "success" => true,
                    "message" => "Statut du votant mis à jour avec succès",
                    "voter" => [
                        "id" => $request->voter_id,
                        "username" => $voter['username'],
                        "status" => $request->status,
                        "is_registered" => $is_registered
                    ]
                ]);
            } else {
                http_response_code(404);
                echo json_encode([
                    "success" => false, 
                    "message" => "Votant non trouvé ou non modifié"
                ]);
            }
        } else {
            http_response_code(503);
            echo json_encode([
                "success" => false, 
                "message" => "Erreur lors de la mise à jour"
            ]);
        }
    } catch(PDOException $e) {
        http_response_code(500);
        echo json_encode([
            "success" => false, 
            "message" => "Erreur serveur: " . $e->getMessage()
        ]);
    }
}
?>