<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header('Location: users.php');
    exit;
}

// --- Récup utilisateur ---
$stmt = $conn->prepare("
    SELECT 
        u.id_user,
        u.email,
        u.id_role,
        u.id_personnel,
        u.is_active
    FROM Users u
    WHERE u.id_user = ?
");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if (!$user) {
    header('Location: users.php');
    exit;
}

// --- Liste des rôles ---
$roles = [];
if ($res = $conn->query("SELECT id_role, libelle_role FROM EntiteRole ORDER BY libelle_role")) {
    while ($row = $res->fetch_assoc()) {
        $roles[] = $row;
    }
    $res->close();
}

// --- Liste du personnel ---
$personnels = [];
if ($res = $conn->query("
    SELECT id_personnel, nom_personnel, prenom_personnel
    FROM EntitePersonnel
    ORDER BY nom_personnel, prenom_personnel
")) {
    while ($row = $res->fetch_assoc()) {
        $personnels[] = $row;
    }
    $res->close();
}

$errors = [];
$success = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email         = trim($_POST['email'] ?? '');
    $id_role       = (int)($_POST['id_role'] ?? 0);
    $is_active     = isset($_POST['is_active']) ? (int)$_POST['is_active'] : 1;
    $id_personnel  = strlen($_POST['id_personnel'] ?? '') ? (int)$_POST['id_personnel'] : null;
    $password      = $_POST['password'] ?? '';
    $password_conf = $_POST['password_confirm'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "L'email n'est pas valide.";
    }

    if ($id_role <= 0) {
        $errors[] = "Le rôle est obligatoire.";
    }

    if ($password !== '' || $password_conf !== '') {
        if (strlen($password) < 8) {
            $errors[] = "Le mot de passe doit contenir au moins 8 caractères.";
        }

        if ($password !== $password_conf) {
            $errors[] = "La confirmation du mot de passe ne correspond pas.";
        }
    }

    // Vérif email déjà utilisé par un autre compte
    if (empty($errors)) {
        $stmt = $conn->prepare("SELECT 1 FROM Users WHERE email = ? AND id_user <> ?");
        $stmt->bind_param("si", $email, $id);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows > 0) {
            $errors[] = "Cet email est déjà utilisé.";
        }

        $stmt->close();
    }

    if (empty($errors)) {
        if ($password !== '') {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $stmt = $conn->prepare("
                UPDATE Users
                SET email = ?, id_role = ?, id_personnel = ?, is_active = ?, password_hash = ?
                WHERE id_user = ?
            ");
            $stmt->bind_param("siiisi", $email, $id_role, $id_personnel, $is_active, $hash, $id);
        } else {
            $stmt = $conn->prepare("
                UPDATE Users
                SET email = ?, id_role = ?, id_personnel = ?, is_active = ?
                WHERE id_user = ?
            ");
            $stmt->bind_param("siiii", $email, $id_role, $id_personnel, $is_active, $id);
        }

        $success = $stmt->execute();
        $stmt->close();

        if ($success) {
            // Recharge les données après modif
            $stmt = $conn->prepare("
                SELECT 
                    u.id_user,
                    u.email,
                    u.id_role,
                    u.id_personnel,
                    u.is_active
                FROM Users u
                WHERE u.id_user = ?
            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $user = $res->fetch_assoc();
            $stmt->close();
        } else {
            $errors[] = "Erreur lors de la modification.";
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Modifier un utilisateur — LPF Clinique</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        .page-wrap {
            max-width: 760px;
            margin: 40px auto;
            padding: 0 20px;
        }

        .card {
            background: #fff;
            border: 1px solid #d9dee8;
            border-radius: 18px;
            padding: 28px;
            box-shadow: 0 4px 18px rgba(0,0,0,0.04);
        }

        .card h2 {
            margin-top: 0;
            margin-bottom: 24px;
            font-size: 20px;
        }

        .field {
            margin-bottom: 18px;
        }

        .field label {
            display: block;
            margin-bottom: 8px;
            color: #4a5568;
            font-size: 14px;
        }

        .field input,
        .field select {
            width: 100%;
            height: 48px;
            border: 1px solid #cfd7e3;
            border-radius: 12px;
            padding: 0 14px;
            font-size: 15px;
            background: #fff;
            box-sizing: border-box;
        }

        .hint {
            margin-top: 6px;
            font-size: 13px;
            color: #6b7280;
        }

        .btn-row {
            display: flex;
            gap: 12px;
            margin-top: 24px;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-height: 48px;
            padding: 0 18px;
            border-radius: 12px;
            border: 1px solid transparent;
            text-decoration: none;
            font-weight: 600;
            cursor: pointer;
        }

        .btn-primary {
            background: #3b82f6;
            color: #fff;
        }

        .btn-secondary {
            background: #fff;
            color: #1f2937;
            border-color: #cfd7e3;
        }

        .alert {
            border-radius: 12px;
            padding: 14px 16px;
            margin-bottom: 18px;
        }

        .alert-error {
            background: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }

        .alert-success {
            background: #ecfdf3;
            color: #166534;
            border: 1px solid #bbf7d0;
        }

        .back-link {
            display: inline-block;
            margin-top: 18px;
            color: #2563eb;
            text-decoration: none;
        }
    </style>
</head>
<body class="page-auth theme-light">

<div class="page-wrap">
    <div class="card">
        <h2>Modifier l'utilisateur</h2>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-error">
                <?php foreach ($errors as $error): ?>
                    <div><?= htmlspecialchars($error) ?></div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">
                L'utilisateur a bien été modifié.
            </div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="field">
                <label for="email">Email *</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    required
                    value="<?= htmlspecialchars($user['email'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="id_role">Rôle *</label>
                <select id="id_role" name="id_role" required>
                    <option value="">— Choisir un rôle —</option>
                    <?php foreach ($roles as $role): ?>
                        <option
                            value="<?= (int)$role['id_role'] ?>"
                            <?= ((int)$role['id_role'] === (int)($user['id_role'] ?? 0)) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($role['libelle_role']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="id_personnel">Associer à un personnel</label>
                <select id="id_personnel" name="id_personnel">
                    <option value="">— Aucun —</option>
                    <?php foreach ($personnels as $personnel): ?>
                        <option
                            value="<?= (int)$personnel['id_personnel'] ?>"
                            <?= ((int)$personnel['id_personnel'] === (int)($user['id_personnel'] ?? 0)) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($personnel['nom_personnel'] . ' ' . $personnel['prenom_personnel']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="field">
                <label for="is_active">Statut</label>
                <select id="is_active" name="is_active">
                    <option value="1" <?= ((int)($user['is_active'] ?? 1) === 1) ? 'selected' : '' ?>>Actif</option>
                    <option value="0" <?= ((int)($user['is_active'] ?? 1) === 0) ? 'selected' : '' ?>>Inactif</option>
                </select>
            </div>

            <div class="field">
                <label for="password">Nouveau mot de passe</label>
                <input type="password" id="password" name="password">
                <div class="hint">Laisser vide pour conserver le mot de passe actuel.</div>
            </div>

            <div class="field">
                <label for="password_confirm">Confirmer le mot de passe</label>
                <input type="password" id="password_confirm" name="password_confirm">
            </div>

            <div class="btn-row">
                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                <a href="users.php" class="btn btn-secondary">Annuler</a>
            </div>
        </form>

        <a href="users.php" class="back-link">← Retour à la gestion des utilisateurs</a>
    </div>
</div>

</body>
</html>