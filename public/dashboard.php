<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Dashboard — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page theme-light">
  <header class="topbar">
    <div class="brand-inline">
      <img src="assets/img/LPFS_logo.png" alt="LPF Clinique">
      <span>LPF Clinique — Console</span>
    </div>
    <nav style="display:flex; gap:12px; align-items:center;">
      <?php if ($_SESSION['role_label']==='ADMIN'): ?>
        <a class="btn" href="signup.php">Créer un compte</a>
      <?php endif; ?>
      <span class="pill"><?=htmlspecialchars($_SESSION['role_label'])?></span>
      <a class="btn" href="logout.php">Déconnexion</a>
    </nav>
  </header>

  <main class="container">
    <!-- HERO -->
    <section class="hero fade-in">
      <img class="illu" src="assets/img/dashboard_hero.jpg" alt="Clinique" onerror="this.style.display='none'">
      <div>
        <h1 style="margin:0 0 4px;">
          Bonjour, <?=htmlspecialchars($_SESSION['email'])?>
        </h1>
        <p class="muted" style="margin:0;">
          Nous sommes le <?=date('d/m/Y')?> • Accès sécurisé au SI de la clinique.
        </p>
      </div>
    </section>

    <?php
// --- Compteurs ---
$totPatients = 0;
$patFuturs   = 0;

if ($res = $conn->query("SELECT COUNT(*) AS total_patients FROM Patient")) {
  $totPatients = (int)$res->fetch_assoc()['total_patients'];
  $res->close();
}

if ($res = $conn->query("
  SELECT COUNT(DISTINCT id_patient) AS patients_futurs
  FROM PreAdmission
  WHERE date_hospitalisation > CURDATE()
    AND statut <> 'ANNULEE'
")) {
  $patFuturs = (int)$res->fetch_assoc()['patients_futurs'];
  $res->close();
}
?>

<section class="grid" style="margin-top:16px;">
  <div class="card">
    <div class="stat">
      <div class="icon" aria-hidden="true">👤</div>
      <div>
        <div class="value"><?= $totPatients ?></div>
        <div class="label">Patients enregistrés</div>
      </div>
    </div>
  </div>

  <div class="card">
    <div class="stat">
      <div class="icon" aria-hidden="true">📅</div>
      <div>
        <div class="value"><?= $patFuturs ?></div>
        <div class="label">Patients avec date future</div>
      </div>
    </div>
  </div>
</section>

<?php
// --- Prochaines pré-admissions (optionnel, joli et utile) ---
$upcoming = [];
$q = "
  SELECT pr.id_preadm, pr.date_hospitalisation, pr.heure_intervention,
         p.nom_naissance, p.prenom
  FROM PreAdmission pr
  JOIN Patient p ON p.id_patient = pr.id_patient
  WHERE pr.date_hospitalisation >= CURDATE()
    AND pr.statut <> 'ANNULEE'
  ORDER BY pr.date_hospitalisation, pr.heure_intervention
  LIMIT 5";
if ($res = $conn->query($q)) {
  while ($row = $res->fetch_assoc()) $upcoming[] = $row;
  $res->close();
}
?>

<section class="card" style="margin-top:16px;">
  <h2 style="margin:0 0 10px;">À venir</h2>
  <?php if (!$upcoming): ?>
    <p class="muted" style="margin:0;">Aucune pré-admission planifiée.</p>
  <?php else: ?>
    <ul class="list">
      <?php foreach ($upcoming as $u): ?>
        <li class="item">
          <span>
            <strong><?=htmlspecialchars($u['prenom'].' '.$u['nom_naissance'])?></strong>
            — <?=date('d/m/Y', strtotime(datetime: $u['date_hospitalisation']))?>
            <?php if ($u['heure_intervention']) echo ' · '.substr($u['heure_intervention'],0,5); ?>
            <span class="meta">#<?= (int)$u['id_preadm'] ?></span>
          </span>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>


    <!-- ACTIONS RAPIDES -->
    <section class="card" style="margin-top:16px;">
      <h2 style="margin:0 0 10px;">Actions rapides</h2>
      <div class="actions">
        <a class="btn btn-primary" href="#" onclick="return false;">Nouvelle pré-admission</a>
          <a class="btn" href="preadm.php">Créer un patient</a>
        <a class="btn" href="#" onclick="return false;">Rechercher un patient</a>
        <a class="btn" href="#" onclick="return false;">Planning interventions</a>
        <a class="btn" href="#" onclick="return false;">Exporter PDF</a>
      </div>
    </section>

    <!-- ACTIVITÉ RÉCENTE / À VENIR -->
    <section class="grid" style="margin-top:16px;">
      <div class="card">
        <h3 style="mar
<a class="btn btn-primary" href="preadm.php">Nouvelle pré-admission</a>
