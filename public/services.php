<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

// On limite aux admins
if (($_SESSION['role_label'] ?? '') !== 'ADMIN') {
    http_response_code(403);
    echo "Accès refusé.";
    exit;
}

$errors = [];
$success = '';
$editing = null;

// --- Récup édition éventuelle ---
if (isset($_GET['edit'])) {
    $editing = (int)$_GET['edit'];
}

// --- POST handling ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $nomservice = trim($_POST['nomservice'] ?? '');
    $id_services = isset($_POST['id_services']) ? (int)$_POST['id_services'] : 0;

    if ($action === 'create' || $action === 'update') {

        if ($nomservice === '') {
            $errors[] = "Le nom du service est obligatoire.";
        } elseif (mb_strlen($nomservice) > 40) {
            $errors[] = "Le nom du service ne doit pas dépasser 40 caractères.";
        }

        if (!$errors) {
            if ($action === 'create') {
                $st = $conn->prepare("INSERT INTO Service (nomservice) VALUES (?)");
                $st->bind_param("s", $nomservice);
                $st->execute();
                $st->close();
                $success = "Service créé avec succès.";
            } else {
                // update
                if ($id_services <= 0) {
                    $errors[] = "Service invalide.";
                } else {
                    $st = $conn->prepare("UPDATE Service SET nomservice=? WHERE id_services=?");
                    $st->bind_param("si", $nomservice, $id_services);
                    $st->execute();
                    $st->close();
                    $success = "Service mis à jour.";
                }
            }
        }

    } elseif ($action === 'delete') {

        if ($id_services <= 0) {
            $errors[] = "Service invalide.";
        } else {
            // TODO : si tu as des contraintes FK, à voir s’il faut d’abord détacher les personnels
            $st = $conn->prepare("DELETE FROM Service WHERE id_services=?");
            $st->bind_param("i", $id_services);
            $st->execute();
            $st->close();
            $success = "Service supprimé.";
        }
    }
}

// --- Liste des services ---
$services = [];
$res = $conn->query("SELECT id_services, nomservice FROM Service ORDER BY nomservice");
while ($row = $res->fetch_assoc()) {
    $services[] = $row;
}
$res->close();

// Si on est en édition, on pré-remplit
$edit_row = null;
if ($editing) {
    foreach ($services as $s) {
        if ((int)$s['id_services'] === $editing) {
            $edit_row = $s;
            break;
        }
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
    .brand-inline{display:flex;align-items:center;gap:8px;font-weight:600}
    .brand-inline img{height:28px}
    .container{max-width:900px;margin:24px auto;padding:0 16px}
    .card{background:#fff;border-radius:16px;border:1px solid #e6e8eb;box-shadow:0 10px 28px rgba(31,50,81,.06);padding:18px;margin-bottom:18px}
    table{width:100%;border-collapse:collapse;font-size:.95rem}
    th,td{padding:8px 6px;border-bottom:1px solid #e6e8eb;text-align:left}
    th{font-weight:600;color:#57606a}
    .actions{display:flex;gap:6px}
    .btn-sm{height:32px;padding:0 10px;font-size:.85rem}
    .alert{border-radius:10px;padding:10px;margin-bottom:12px}
    .alert.error{background:#fde8e7;border:1px solid #f4c7c5;color:#7a271a}
    .alert.success{background:#e6f4ea;border:1px solid #9be7c7;color:#135c32}
    .form-inline{display:flex;gap:10px;flex-wrap:wrap;align-items:center}
    .form-inline .input{height:38px;padding:6px 10px}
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
      <ul style="margin:4px 0 0 18px;">
        <?php foreach($errors as $e): ?><li><?= htmlspecialchars($e) ?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php elseif ($success): ?>
    <div class="alert success">
      <?= htmlspecialchars($success) ?>
    </div>
  <?php endif; ?>

  <section class="card">
    <h2><?= $edit_row ? "Modifier un service" : "Créer un service" ?></h2>
    <form method="post" class="form-inline">
      <input type="hidden" name="action" value="<?= $edit_row ? 'update' : 'create' ?>">
      <?php if ($edit_row): ?>
        <input type="hidden" name="id_services" value="<?= (int)$edit_row['id_services'] ?>">
      <?php endif; ?>

      <div style="flex:1;min-width:220px">
        <label style="display:block;font-size:.85rem;color:#57606a;margin-bottom:4px">
          Nom du service
        </label>
        <input
          type="text"
          name="nomservice"
          class="input"
          maxlength="40"
          value="<?= htmlspecialchars($edit_row['nomservice'] ?? '') ?>"
          placeholder="Ex : Radiologie, Neurologie…">
      </div>

      <button type="submit" class="btn btn-primary btn-sm">
        <?= $edit_row ? 'Enregistrer' : 'Ajouter' ?>
      </button>

      <?php if ($edit_row): ?>
        <a class="btn btn-sm" href="services.php">Annuler</a>
      <?php endif; ?>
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
            <th>ID</th>
            <th>Nom du service</th>
            <th style="width:150px;">Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php foreach ($services as $s): ?>
          <tr>
            <td>#<?= (int)$s['id_services'] ?></td>
            <td><?= htmlspecialchars($s['nomservice']) ?></td>
            <td>
              <div class="actions">
                <a class="btn btn-sm" href="services.php?edit=<?= (int)$s['id_services'] ?>">Modifier</a>

                <form method="post" onsubmit="return confirm('Supprimer ce service ?');">
                  <input type="hidden" name="action" value="delete">
                  <input type="hidden" name="id_services" value="<?= (int)$s['id_services'] ?>">
                  <button type="submit" class="btn btn-sm" style="background:#fef2f2;border-color:#fca5a5;color:#b91c1c">
                    Supprimer
                  </button>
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
</body>
</html>
