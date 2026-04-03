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
    SELECT id_personnel, nom_personnel, prenom_personnel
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

// Vérifie s'il existe un compte utilisateur lié
$stmt = $conn->prepare("SELECT 1 FROM Users WHERE id_personnel = ? LIMIT 1");
$stmt->bind_param("i", $id);
$stmt->execute();
$stmt->store_result();
$hasUser = $stmt->num_rows > 0;
$stmt->close();

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($hasUser) {
        $error = "Impossible de supprimer ce personnel car un compte utilisateur lui est encore associé.";
    } else {
        $stmt = $conn->prepare("DELETE FROM EntitePersonnel WHERE id_personnel = ?");
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();

        header('Location: personnel.php');
        exit;
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Supprimer un personnel — LPF Clinique</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-auth theme-light">
    <div style="max-width:600px;margin:60px auto;background:#fff;padding:30px;border-radius:18px;border:1px solid #d9dee8;box-shadow:0 4px 18px rgba(0,0,0,.04);">
        <h2 style="margin-top:0;">Confirmer la suppression</h2>

        <?php if ($error): ?>
            <div style="border-radius:12px;padding:14px 16px;margin-bottom:18px;background:#fef2f2;color:#991b1b;border:1px solid #fecaca;">
                <?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <p>
            Voulez-vous vraiment supprimer le personnel
            <strong><?= htmlspecialchars($personnel['nom_personnel'] . ' ' . $personnel['prenom_personnel']) ?></strong> ?
        </p>

        <?php if ($hasUser): ?>
            <p style="color:#991b1b;">
                Un compte utilisateur est actuellement lié à ce personnel. Supprime d’abord le compte utilisateur ou détache-le.
            </p>
        <?php endif; ?>

        <form method="post" style="display:flex;gap:12px;margin-top:20px;flex-wrap:wrap;">
            <button
                type="submit"
                <?= $hasUser ? 'disabled' : '' ?>
                style="padding:12px 18px;border:none;border-radius:12px;background:#dc2626;color:#fff;font-weight:600;cursor:pointer;<?= $hasUser ? 'opacity:.6;cursor:not-allowed;' : '' ?>">
                Oui, supprimer
            </button>

            <a href="personnel.php" style="padding:12px 18px;border:1px solid #cfd7e3;border-radius:12px;text-decoration:none;color:#111827;background:#fff;">
                Annuler
            </a>
        </form>
    </div>
</body>
</html>