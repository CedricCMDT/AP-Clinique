<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

// Sécurité : admin only
if (($_SESSION['role_label'] ?? '') !== 'ADMIN') {
  http_response_code(403);
  exit('Accès refusé.');
}

// Active les erreurs mysqli (FINI le “ça marche mais non”)
mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }

// CSRF
if (empty($_SESSION['csrf'])) {
  $_SESSION['csrf'] = bin2hex(random_bytes(32));
}

$errors  = [];
$success = '';

// Lecture message success via GET (PRG)
if (isset($_GET['ok'])) {
  $map = [
    'created' => 'Service créé avec succès.',
    'updated' => 'Service mis à jour.',
    'deleted' => 'Service supprimé.',
  ];
  $success = $map[$_GET['ok']] ?? '';
}

// --- Récup édition éventuelle ---
$editing_id = isset($_GET['edit']) ? (int)$_GET['edit'] : 0;

// --- POST handling ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
  try {
    // CSRF
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
      throw new Exception("CSRF invalide.");
    }

    $action      = $_POST['action'] ?? '';
    $nomservice  = trim($_POST['nomservice'] ?? '');
    $id_services = isset($_POST['id_services']) ? (int)$_POST['id_services'] : 0;

    // Responsable (id_personnel)
    // (nullable -> null ; sinon tu peux forcer obligatoire)
    $id_personnel = $_POST['id_personnel'] ?? '';
    $id_personnel = (strlen($id_personnel) ? (int)$id_personnel : null);

    if ($action === 'create' || $action === 'update') {
      if ($nomservice === '') {
        $errors[] = "Le nom du service est obligatoire.";
      } elseif (mb_strlen($nomservice) > 40) {
        $errors[] = "Le nom du service ne doit pas dépasser 40 caractères.";
      }

      // Si ta colonne id_personnel est NOT NULL, dé-commente ça :
      /*
      if ($id_personnel === null) {
        $errors[] = "Choisis un responsable (personnel).";
      }
      */

      if (!$errors) {
        if ($action === 'create') {
          // Insert complet (nomservice + id_personnel)
          $st = $conn->prepare("INSERT INTO Service (nomservice, id_personnel) VALUES (?, ?)");
          // bind null OK avec type "i" si variable = null
          $st->bind_param("si", $nomservice, $id_personnel);
          $st->execute();
          $st->close();

          header("Location: services.php?ok=created");
          exit;

        } else { // update
          if ($id_services <= 0) {
            $errors[] = "Service invalide.";
          } else {
            $st = $conn->prepare("UPDATE Service SET nomservice=?, id_personnel=? WHERE id_services=?");
            $st->bind_param("sii", $nomservice, $id_personnel, $id_services);
            $st->execute();
            $st->close();

            header("Location: services.php?ok=updated");
            exit;
          }
        }
      }

    } elseif ($action === 'delete') {
      if ($id_services <= 0) {
        $errors[] = "Service invalide.";
      } else {
        $st = $conn->prepare("DELETE FROM Service WHERE id_services=?");
        $st->bind_param("i", $id_services);
        $st->execute();
        $st->close();

        header("Location: services.php?ok=deleted");
        exit;
      }
    } else {
      $errors[] = "Action inconnue.";
    }

  } catch (Throwable $e) {
    $errors[] = "Erreur SQL / serveur : " . $e->getMessage();
  }
}

// --- Liste du personnel pour le select ---
$personnels = [];
$res = $conn->query("SELECT id_personnel, nom_personnel, prenom_personnel FROM EntitePersonnel ORDER BY nom_personnel, prenom_personnel");
while ($row = $res->fetch_assoc()) $personnels[] = $row;
$res->close();

// --- Liste des services (avec nom du responsable) ---
$services = [];
$sql = "
  SELECT s.id_services, s.nomservice, s.id_personnel,
         p.nom_personnel, p.prenom_personnel
  FROM Service s
  LEFT JOIN EntitePersonnel p ON p.id_personnel = s.id_personnel
  ORDER BY s.nomservice
";
$res = $conn->query($sql);
while ($row = $res->fetch_assoc()) $services[] = $row;
$res->close();

// --- Ligne en édition (préremplissage) ---
$edit_row = null;
if ($editing_id) {
  foreach ($services as $s) {
    if ((int)$s['id_services'] === $editing_id) { $edit_row = $s; break; }
  }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Gestion des services — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .topbar{display:flex;justify-content:space-between;align-items:center;padding:12px 16px;background:#fff;border-bottom:1px solid #e6e8eb}
    .brand-inline{display:flex;align-items:center;gap:8px;font-weight:700}
    .brand-inline img{height:28px}
    .container{max-width:950px;margin:24px auto;padding:0 16px}
    .card{background:#fff;border-radius:16px;border:1px solid #e6e8eb;box-shadow:0 10px 28px rgba(31,50,81,.06);padding:18px;margin-bottom:18px}
    table{width:100%;border-collapse:collapse;font-size:.95rem}
    th,td{padding:10px 8px;border-bottom:1px solid #e6e8eb;text-align:left;vertical-align:middle}
    th{font-weight:700;color:#57606a}
    .actions{display:flex;gap:8px;align-items:center}
    .btn-sm{height:34px;padding:0 12px;font-size:.86rem}
    .alert{border-radius:10px;padding:10px;margin-bottom:12px}
    .alert.error{background:#fde8e7;border:1px solid #f4c7c5;color:#7a271a}
    .alert.success{background:#e6f4ea;border:1px solid #9be7c7;color:#135c32}
    .form-grid{display:grid;gap:12px;grid-template-columns: 1fr 260px 180px;align-items:end}
    .form-grid .input, .form-grid select{height:40px}
    label{display:block;font-size:.85rem;color:#57606a;margin-bottom:6px}
    .muted{color:#57606a}
    .danger{background:#fef2f2;border:1px solid #fca5a5;color:#b91c1c}
  </style>
</head>
<body class="page theme-light">
<header class="topbar">
  <div class="brand-inline">
    <img src="assets/img/LPFS_logo.png" alt="LPF Clinique">
    <span>Gestion des services</span>
  </div>
  <nav>
    <a class="btn" href="dashboard.php">Retour au tableau de bord</a>
  </nav>
</header>

<main class="container">

  <?php if ($errors): ?>
    <div class="alert error">
      <strong>Erreur :</strong>
      <ul style="margin:6px 0 0 18px;">
        <?php foreach($errors as $e): ?><li><?= h($e) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php elseif ($success): ?>
    <div class="alert success"><?= h($success) ?></div>
  <?php endif; ?>

  <section class="card">
    <h2><?= $edit_row ? "Modifier un service" : "Créer un service" ?></h2>

    <form method="post" class="form-grid" autocomplete="off">
      <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
      <input type="hidden" name="action" value="<?= $edit_row ? 'update' : 'create' ?>">
      <?php if ($edit_row): ?>
        <input type="hidden" name="id_services" value="<?= (int)$edit_row['id_services'] ?>">
      <?php endif; ?>

      <div>
        <label>Nom du service</label>
        <input
          type="text"
          name="nomservice"
          class="input"
          maxlength="40"
          value="<?= h($edit_row['nomservice'] ?? '') ?>"
          placeholder="Ex : Radiologie, Neurologie…"
          required>
      </div>

      <div>
        <label>Responsable (personnel)</label>
        <select name="id_personnel" class="input">
          <option value="">— Aucun —</option>
          <?php foreach ($personnels as $p): ?>
            <?php
              $selected = ($edit_row && $edit_row['id_personnel'] !== null && (int)$edit_row['id_personnel'] === (int)$p['id_personnel']);
            ?>
            <option value="<?= (int)$p['id_personnel'] ?>" <?= $selected ? 'selected' : '' ?>>
              <?= h($p['nom_personnel'].' '.$p['prenom_personnel']) ?>
            </option>
          <?php endforeach; ?>
        </select>
        <div class="muted" style="font-size:.85rem;margin-top:6px">
          Si ta colonne <code>id_personnel</code> est obligatoire, choisis un responsable.
        </div>
      </div>

      <div style="display:flex;gap:10px;justify-content:flex-end;align-items:center">
        <button type="submit" class="btn btn-primary btn-sm">
          <?= $edit_row ? 'Enregistrer' : 'Ajouter' ?>
        </button>
        <?php if ($edit_row): ?>
          <a class="btn btn-sm" href="services.php">Annuler</a>
        <?php endif; ?>
      </div>
    </form>
  </section>

  <section class="card">
    <h2>Liste des services</h2>

    <?php if (!$services): ?>
      <p class="muted">Aucun service pour le moment.</p>
    <?php else: ?>
      <table>
        <thead>
          <tr>
            <th style="width:90px">ID</th>
            <th>Nom du service</th>
            <th>Responsable</th>
            <th style="width:190px">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($services as $s): ?>
          <tr>
            <td>#<?= (int)$s['id_services'] ?></td>
            <td><?= h($s['nomservice']) ?></td>
            <td>
              <?php if (!empty($s['id_personnel'])): ?>
                <?= h(($s['nom_personnel'] ?? '').' '.($s['prenom_personnel'] ?? '')) ?>
              <?php else: ?>
                <span class="muted">—</span>
              <?php endif; ?>
            </td>
            <td>
              <div class="actions">
                <a class="btn btn-sm" href="services.php?edit=<?= (int)$s['id_services'] ?>">Modifier</a>

                <form method="post" class="js-del" style="margin:0">
                  <input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id_services" value="<?= (int)$s['id_services'] ?>">
                  <button type="submit" class="btn btn-sm danger">Supprimer</button>
                </form>
              </div>
            </td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    <?php endif; ?>
  </section>

</main>

<script>
  document.querySelectorAll('form.js-del').forEach(f => {
    f.addEventListener('submit', (e) => {
      if (!confirm('Supprimer ce service ?')) e.preventDefault();
    });
  });
</script>
</body>
</html>
