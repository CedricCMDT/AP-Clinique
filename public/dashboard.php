<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// CSRF pour les futures pages de confirmation
if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$roleLabel = $_SESSION['role_label'] ?? '';
$canManagePreadm = in_array($roleLabel, ['ADMIN', 'SECRETAIRE'], true);

?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Dashboard — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    body { background:#f7f9fb; color:#1d2a35; font-family:"Inter",sans-serif; margin:0; }
    .topbar { display:flex; justify-content:space-between; align-items:center; padding:14px 28px; background:#fff;
              box-shadow:0 2px 8px rgba(0,0,0,.05); position:sticky; top:0; z-index:50; }
    .brand-inline { display:flex; align-items:center; gap:10px; font-weight:700; font-size:1.1rem; }
    .brand-inline img { height:30px; }
    .pill { background:#e8f0fe; color:#1a73e8; padding:6px 14px; border-radius:999px; font-weight:600; font-size:.9rem; }
    .btn { padding:8px 16px; border-radius:8px; border:1px solid #d0d7de; background:#fff;
           cursor:pointer; font-weight:600; transition:.2s; text-decoration:none; color:#1d2a35; display:inline-block; }
    .btn:hover { background:#f1f3f6; }
    .btn-primary { background:#1a73e8; color:#fff; border:none; }
    .btn-primary:hover { background:#0f5cd3; }
    .btn-danger { background:#d93025; color:#fff; border:none; }
    .btn-danger:hover { background:#b2221a; }
    .btn-sm { padding:4px 10px; font-size:.85rem; }
    .container { max-width:900px; margin:32px auto; padding:0 20px; }
    .card { background:#fff; border-radius:16px; box-shadow:0 4px 18px rgba(0,0,0,.06); padding:20px; margin-bottom:20px; transition:.3s; }
    .card:hover { transform:translateY(-2px); box-shadow:0 6px 24px rgba(0,0,0,.08); }
    .grid { display:grid; gap:16px; grid-template-columns:repeat(auto-fit,minmax(280px,1fr)); }
    .stat { display:flex; align-items:center; gap:12px; }
    .stat .icon { font-size:1.8rem; }
    .stat .value { font-size:1.8rem; font-weight:700; }
    .stat .label { color:#667781; font-size:.9rem; }
    .list { list-style:none; padding:0; margin:0; }
    .list .item { padding:8px 0; border-bottom:1px solid #e9ecef; }
    .list .item:last-child { border-bottom:none; }
    .meta { color:#999; font-size:.85rem; margin-left:6px; }
    .hero { display:flex; align-items:center; gap:16px; padding:10px 0; }
    .hero img { width:90px; height:90px; object-fit:cover; border-radius:50%; box-shadow:0 2px 8px rgba(0,0,0,.1); }
    .muted { color:#667781; font-size:.9rem; }
    h1,h2,h3 { margin:0 0 10px; }
    .actions-line { display:flex; gap:8px; margin-top:4px; }
  </style>
</head>

<body>
<header class="topbar">
  <div class="brand-inline">
    <img src="assets/img/LPFS_logo.png" alt="LPF Clinique">
    <span>LPF Clinique — Console</span>
  </div>
  <nav style="display:flex; gap:12px; align-items:center;">
    <?php if ($roleLabel === 'ADMIN'): ?>
      <a class="btn" href="signup.php">Créer un compte</a>
    <?php endif; ?>
    <span class="pill"><?= htmlspecialchars($roleLabel) ?></span>
    <a class="btn" href="logout.php">Déconnexion</a>
  </nav>
</header>

<?php
$email = $_SESSION['email'] ?? '';
$displayName = '';

if (!empty($email)) {
    // tout ce qu'il y a avant le @
    $local = explode('@', $email)[0];

    // si format type "jackeline.dupont", on remplace les points par des espaces
    $local = str_replace('.', ' ', $local);

    // Met en majuscule la première lettre de chaque mot (UTF-8 friendly)
    $displayName = mb_convert_case($local, MB_CASE_TITLE, 'UTF-8');
}
?>

<main class="container">
  <section class="hero">
    <img src="../public/assets/img/LPFS_logo.png" alt="Clinique">
    <div>
      <h1>Bonjour, <?= htmlspecialchars($displayName ?: 'Utilisateur') ?></h1>
      <p class="muted">Nous sommes le <?= date('d/m/Y') ?> • Accès sécurisé au SI de la clinique.</p>
    </div>
  </section>

  <?php
  // ---- Compteurs globaux ----
  $totPatients = 0;
  $patFuturs   = 0;

  if ($res = $conn->query("SELECT COUNT(*) AS total FROM Patient")) {
      $row = $res->fetch_assoc();
      $totPatients = (int)$row['total'];
      $res->close();
  }

  if ($res = $conn->query("
      SELECT COUNT(DISTINCT num_secu) AS total
      FROM PreAdmission
      WHERE date_hospitalisation > CURDATE()
        AND statut <> 'ANNULEE'
  ")) {
      $row = $res->fetch_assoc();
      $patFuturs = (int)$row['total'];
      $res->close();
  }
  ?>

  <section class="grid" style="margin-top:16px;">
    <div class="card">
      <div class="stat">
        <div class="icon">👤</div>
        <div>
          <div class="value"><?= $totPatients ?></div>
          <div class="label">Patients enregistrés</div>
        </div>
      </div>
    </div>

    <div class="card">
      <div class="stat">
        <div class="icon">📅</div>
        <div>
          <div class="value"><?= $patFuturs ?></div>
          <div class="label">Patients avec date future</div>
        </div>
      </div>
    </div>
  </section>

  <?php
  // ---- Pré-admissions à venir ----
  $upcoming = [];
  $sqlUpcoming = "
    SELECT pr.id_preadm,
           pr.date_hospitalisation,
           pr.heure_intervention,
           p.nom_naissance,
           p.prenom
    FROM PreAdmission pr
    JOIN Patient p ON p.num_secu = pr.num_secu
    WHERE pr.date_hospitalisation >= CURDATE()
      AND pr.statut <> 'ANNULEE'
    ORDER BY pr.date_hospitalisation, pr.heure_intervention
    LIMIT 5
  ";

  if ($res = $conn->query($sqlUpcoming)) {
      while ($row = $res->fetch_assoc()) {
          $upcoming[] = $row;
      }
      $res->close();
  }
  ?>

  <section class="card">
    <h2>À venir</h2>
    <?php if (!$upcoming): ?>
      <p class="muted">Aucune pré-admission planifiée.</p>
    <?php else: ?>
      <ul class="list">
        <?php foreach ($upcoming as $u): ?>
          <li class="item">
            <strong><?= htmlspecialchars($u['prenom'].' '.$u['nom_naissance']) ?></strong>
            — <?= date('d/m/Y', strtotime($u['date_hospitalisation'])) ?>
            <?php if (!empty($u['heure_intervention'])): ?>
              · <?= htmlspecialchars(substr($u['heure_intervention'], 0, 5)) ?>
            <?php endif; ?>
            <span class="meta">#<?= (int)$u['id_preadm'] ?></span>

            <?php if ($canManagePreadm): ?>
              <div class="actions-line">
                <!-- Modifier : redirection vers une page de confirmation d’édition ou direct vers edit -->
                <a class="btn btn-sm btn-primary"
                   href="preadmission_edit_confirm.php?id_preadm=<?= (int)$u['id_preadm'] ?>">
                  Modifier
                </a>

                <!-- Supprimer : passe par une page de confirmation serveur -->
                <a class="btn btn-sm btn-danger"
                   href="preadmission_delete_confirm.php?id_preadm=<?= (int)$u['id_preadm'] ?>">
                  Supprimer
                </a>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </section>

  <!-- Actions rapides -->
  <section class="card">
    <h2>Actions rapides</h2>
    <div style="display:flex; gap:10px; flex-wrap:wrap;">
      <?php if ($canManagePreadm): ?>
        <a class="btn btn-primary" href="preadm.php">Nouvelle pré-admission</a>
      <?php endif; ?>
    </div>
  </section>
</main>
</body>
</html>
