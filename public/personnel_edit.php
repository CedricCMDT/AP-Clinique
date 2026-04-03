<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    header('Location: personnel.php');
    exit;
}

// Récup du personnel
$stmt = $conn->prepare("
    SELECT id_personnel, nom_personnel, prenom_personnel, role_personnel
    FROM EntitePersonnel
    WHERE id_personnel = ?
");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$personnel = $res->fetch_assoc();
$stmt->close();

if (!$personnel) {
    header('Location: personnel.php');
    exit;
}

$error = '';
$ok = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom_personnel    = trim($_POST['nom_personnel'] ?? '');
    $prenom_personnel = trim($_POST['prenom_personnel'] ?? '');
    $role_personnel   = (int)($_POST['role_personnel'] ?? 0);

    if ($nom_personnel === '' || $prenom_personnel === '') {
        $error = "Le nom et le prénom sont obligatoires.";
    } elseif ($role_personnel <= 0) {
        $error = "Choisis un rôle pour le personnel.";
    } else {
        $stmt = $conn->prepare("
            UPDATE EntitePersonnel
            SET nom_personnel = ?, prenom_personnel = ?, role_personnel = ?
            WHERE id_personnel = ?
        ");
        $stmt->bind_param("ssii", $nom_personnel, $prenom_personnel, $role_personnel, $id);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            $stmt = $conn->prepare("
                SELECT id_personnel, nom_personnel, prenom_personnel, role_personnel
                FROM EntitePersonnel
                WHERE id_personnel = ?
            ");
            $stmt->bind_param("i", $id);
            $stmt->execute();
            $res = $stmt->get_result();
            $personnel = $res->fetch_assoc();
            $stmt->close();
        } else {
            $error = "Erreur lors de la modification.";
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Modifier un personnel — LPF Clinique</title>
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
        <h2>Modifier le personnel</h2>

        <?php if ($error): ?>
            <div class="alert alert-error"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <?php if ($ok): ?>
            <div class="alert alert-success">Le personnel a bien été modifié.</div>
        <?php endif; ?>

        <form method="post" autocomplete="off">
            <div class="field">
                <label for="nom_personnel">Nom</label>
                <input
                    type="text"
                    id="nom_personnel"
                    name="nom_personnel"
                    required
                    value="<?= htmlspecialchars($personnel['nom_personnel'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="prenom_personnel">Prénom</label>
                <input
                    type="text"
                    id="prenom_personnel"
                    name="prenom_personnel"
                    required
                    value="<?= htmlspecialchars($personnel['prenom_personnel'] ?? '') ?>">
            </div>

            <div class="field">
                <label for="role_personnel">Rôle du personnel</label>
                <select id="role_personnel" name="role_personnel" required>
                    <option value="">— Choisir —</option>
                    <option value="1" <?= ((int)($personnel['role_personnel'] ?? 0) === 1) ? 'selected' : '' ?>>Admin</option>
                    <option value="2" <?= ((int)($personnel['role_personnel'] ?? 0) === 2) ? 'selected' : '' ?>>Secrétaire</option>
                    <option value="3" <?= ((int)($personnel['role_personnel'] ?? 0) === 3) ? 'selected' : '' ?>>Médecin</option>
                    <option value="4" <?= ((int)($personnel['role_personnel'] ?? 0) === 4) ? 'selected' : '' ?>>Autre</option>
                </select>
            </div>

            <div class="btn-row">
                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
                <a href="personnel.php" class="btn btn-secondary">Annuler</a>
            </div>
        </form>

        <a href="personnel.php" class="back-link">← Retour à la gestion du personnel</a>
    </div>
</div>

</body>
</html>