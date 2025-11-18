<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$roleLabel = $_SESSION['role_label'] ?? '';
if (!in_array($roleLabel, ['ADMIN', 'SECRETAIRE'], true)) {
    http_response_code(403);
    exit('Accès refusé.');
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/** @var mysqli $conn */

// URL de la page d'édition réelle
$editPage = 'preadm.php';

// ============ POST : traitement ============

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (empty($_POST['csrf']) || !hash_equals($_SESSION['csrf'], $_POST['csrf'])) {
        http_response_code(403);
        exit('Jeton CSRF invalide.');
    }

    $id = (int)($_POST['id_preadm'] ?? 0);
    $confirm = $_POST['confirm'] ?? 'no';

    if ($id <= 0) {
        http_response_code(400);
        exit('ID invalide.');
    }

    if ($confirm === 'yes') {
        // Redirige vers le formulaire d’édition
        header('Location: '.$editPage.'?id_preadm='.$id);
        exit;
    }

    header('Location: dashboard.php?flash=action_annulee');
    exit;
}

// ============ GET : affichage confirmation ============

$id = (int)($_GET['id_preadm'] ?? 0);
if ($id <= 0) {
    http_response_code(400);
    exit('Pré-admission inconnue.');
}

$sql = "
    SELECT pr.id_preadm,
           pr.date_hospitalisation,
           pr.heure_intervention,
           p.nom_naissance,
           p.prenom
    FROM PreAdmission pr
    JOIN Patient p ON p.num_secu = pr.num_secu
    WHERE pr.id_preadm = ?
    LIMIT 1
";

$stmt = $conn->prepare($sql);
$stmt->bind_param('i', $id);
$stmt->execute();
$result = $stmt->get_result();
$preadm = $result->fetch_assoc();
$stmt->close();

if (!$preadm) {
    http_response_code(404);
    exit('Pré-admission introuvable.');
}

?>
<!doctype html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Modifier une pré-admission</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { font-family:"Inter",sans-serif; background:#f7f9fb; color:#1d2a35; }
        .container { max-width:600px; margin:40px auto; background:#fff; padding:24px;
                     border-radius:16px; box-shadow:0 4px 18px rgba(0,0,0,.06); }
        .btn { padding:8px 16px; border-radius:8px; border:1px solid #d0d7de; background:#fff;
               cursor:pointer; font-weight:600; text-decoration:none; display:inline-block; }
        .btn-primary { background:#1a73e8; color:#fff; border:none; }
        .btn + .btn { margin-left:8px; }
        .muted { color:#667781; font-size:.9rem; }
    </style>
</head>
<body>
<div class="container">
    <h1>Modifier la pré-admission #<?= (int)$preadm['id_preadm'] ?> ?</h1>

    <p>
        Patient :
        <strong><?= htmlspecialchars($preadm['prenom'].' '.$preadm['nom_naissance']) ?></strong><br>
        Date d'hospitalisation :
        <strong><?= htmlspecialchars(date('d/m/Y', strtotime($preadm['date_hospitalisation']))) ?></strong>
        <?php if (!empty($preadm['heure_intervention'])): ?>
            · <?= htmlspecialchars(substr($preadm['heure_intervention'], 0, 5)) ?>
        <?php endif; ?>
    </p>

    <p class="muted">
        Vous allez être redirigé vers le formulaire d’édition de cette pré-admission.
    </p>

    <form method="post">
        <input type="hidden" name="id_preadm" value="<?= (int)$preadm['id_preadm'] ?>">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

        <button type="submit" name="confirm" value="yes" class="btn btn-primary">
            Oui, modifier cette pré-admission
        </button>

        <button type="submit" name="confirm" value="no" class="btn">
            Annuler
        </button>
    </form>
</div>
</body>
</html>
