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

// CSRF
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

/** @var mysqli $conn */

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
        // Soft delete : on annule la pré-admission
        $stmt = $conn->prepare("
            UPDATE PreAdmission
            SET statut = 'ANNULEE'
            WHERE id_preadm = ?
            LIMIT 1
        ");
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $stmt->close();

        header('Location: dashboard.php?flash=preadm_supprimee');
        exit;
    }

    // Si "non" → retour dashboard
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
    <title>Supprimer une pré-admission</title>
    <link rel="stylesheet" href="assets/css/style.css">
    <style>
        body { font-family: "Inter", sans-serif; background:#f7f9fb; color:#1d2a35; }
        .container { max-width:600px; margin:40px auto; background:#fff; padding:24px;
                     border-radius:16px; box-shadow:0 4px 18px rgba(0,0,0,.06); }
        .btn { padding:8px 16px; border-radius:8px; border:1px solid #d0d7de; background:#fff;
               cursor:pointer; font-weight:600; text-decoration:none; display:inline-block; }
        .btn-primary { background:#1a73e8; color:#fff; border:none; }
        .btn-danger { background:#d93025; color:#fff; border:none; }
        .btn + .btn { margin-left:8px; }
        .muted { color:#667781; font-size:.9rem; }
    </style>
</head>
<body>
<div class="container">
    <h1>Supprimer la pré-admission #<?= (int)$preadm['id_preadm'] ?> ?</h1>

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
        Cette action mettra la pré-admission en statut <strong>ANNULEE</strong>.
        Elle ne sera plus visible dans les pré-admissions à venir.
    </p>

    <form method="post">
        <input type="hidden" name="id_preadm" value="<?= (int)$preadm['id_preadm'] ?>">
        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

        <button type="submit" name="confirm" value="yes" class="btn btn-danger">
            Oui, annuler cette pré-admission
        </button>

        <button type="submit" name="confirm" value="no" class="btn">
            Non, revenir au tableau de bord
        </button>
    </form>
</div>
</body>
</html>
