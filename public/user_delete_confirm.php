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

$stmt = $conn->prepare("SELECT id_user, email FROM Users WHERE id_user = ?");
$stmt->bind_param("i", $id);
$stmt->execute();
$res = $stmt->get_result();
$user = $res->fetch_assoc();
$stmt->close();

if (!$user) {
    header('Location: users.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $stmt = $conn->prepare("DELETE FROM Users WHERE id_user = ?");
    $stmt->bind_param("i", $id);
    $stmt->execute();
    $stmt->close();

    header('Location: users.php');
    exit;
}
?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Supprimer un utilisateur — LPF Clinique</title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-auth theme-light">
    <div style="max-width:600px;margin:60px auto;background:#fff;padding:30px;border-radius:18px;border:1px solid #d9dee8;box-shadow:0 4px 18px rgba(0,0,0,.04);">
        <h2 style="margin-top:0;">Confirmer la suppression</h2>
        <p>Voulez-vous vraiment supprimer le compte <strong><?= htmlspecialchars($user['email']) ?></strong> ?</p>

        <form method="post" style="display:flex;gap:12px;margin-top:20px;flex-wrap:wrap;">
            <button type="submit" style="padding:12px 18px;border:none;border-radius:12px;background:#dc2626;color:#fff;font-weight:600;cursor:pointer;">
                Oui, supprimer
            </button>
            <a href="users.php" style="padding:12px 18px;border:1px solid #cfd7e3;border-radius:12px;text-decoration:none;color:#111827;background:#fff;">
                Annuler
            </a>
        </form>
    </div>
</body>
</html>