<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

// --- Récup liste des services ---
$services = [];
if ($res = $conn->query("SELECT id_services, nomservice FROM Service ORDER BY nomservice")) {
    while ($row = $res->fetch_assoc()) {
        $services[] = $row;
    }
    $res->close();
}

$error  = '';
$ok     = false;

// Pour garder les valeurs saisies en cas d’erreur
$email_val        = '';
$id_role_val      = 0;
$id_personnel_val = '';
$id_service_val   = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email        = trim($_POST['email'] ?? '');
    $pwd          = $_POST['password'] ?? '';
    $id_role      = (int)($_POST['id_role'] ?? 0);
    $id_personnel = strlen($_POST['id_personnel'] ?? '') ? (int)$_POST['id_personnel'] : null;
    $id_services  = strlen($_POST['id_services'] ?? '') ? (int)$_POST['id_services'] : null;

    // on stocke pour re-remplir le formulaire
    $email_val        = $email;
    $id_role_val      = $id_role;
    $id_personnel_val = $id_personnel;
    $id_service_val   = $id_services;

    // --- Vérifs de base ---
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide.";
    } elseif (strlen($pwd) < 8) {
        $error = "Mot de passe trop court (8 caractères minimum).";
    } elseif ($id_role <= 0) {
        $error = "Choisis un rôle.";
    } else {
        // Email déjà utilisé ?
        $stmt = $conn->prepare("SELECT 1 FROM Users WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->store_result();

        if ($stmt->num_rows) {
            $error = "Email déjà utilisé.";
        }
        $stmt->close();

        if (!$error) {
            // Création du compte
            $hash = password_hash($pwd, PASSWORD_DEFAULT);
            $sql  = "INSERT INTO Users (email, password_hash, id_role, id_personnel)
                     VALUES (?,?,?,?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssii", $email, $hash, $id_role, $id_personnel);
            $ok = $stmt->execute();
            $stmt->close();

            if ($ok && $id_personnel && $id_services) {
                // Associe le personnel au service choisi
                $stmt = $conn->prepare("UPDATE Service SET id_personnel = ? WHERE id_services = ?");
                $stmt->bind_param("ii", $id_personnel, $id_services);
                $stmt->execute();
                $stmt->close();
            }

            if ($ok) {
                // reset des valeurs pour avoir un formulaire propre
                $email_val        = '';
                $id_role_val      = 0;
                $id_personnel_val = '';
                $id_service_val   = '';
            } else {
                $error = "Erreur lors de la création du compte.";
            }
        }
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Créer un compte — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-auth theme-light">
  <main class="auth-wrap">
    <div class="brand">
      <img src="assets/img/LPFS_logo.png" alt="LPF Clinique" style="width:32px;height:32px">
      <div>
        <strong>LPF Clinique — Console</strong>
        <div class="subtitle">Création d’un compte (ADMIN)</div>
      </div>
    </div>

    <div class="card">
      <h1 style="margin-top:0;font-size:1.3rem;">Nouveau compte utilisateur</h1>

      <?php if ($error): ?>
        <div class="alert error"><?= htmlspecialchars($error) ?></div>
      <?php endif; ?>

      <?php if ($ok && !$error): ?>
        <div class="alert success">Compte créé avec succès.</div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="form-group">
          <label for="email">Email *</label>
          <input
            type="email"
            id="email"
            name="email"
            class="input"
            required
            value="<?= htmlspecialchars($email_val) ?>">
        </div>

        <div class="form-group">
          <label for="password">Mot de passe *</label>
          <input
            type="password"
            id="password"
            name="password"
            class="input"
            required
            minlength="8">
        </div>

        <div class="form-group">
          <label for="id_role">Rôle *</label>
          <select id="id_role" name="id_role" class="input" required>
            <option value="">— Choisir un rôle —</option>
            <?php
              $res = $conn->query("SELECT id_role, libelle_role FROM EntiteRole ORDER BY libelle_role");
              while ($r = $res->fetch_assoc()):
                $sel = ((int)$r['id_role'] === (int)$id_role_val) ? 'selected' : '';
            ?>
              <option value="<?= (int)$r['id_role'] ?>" <?= $sel ?>>
                <?= htmlspecialchars($r['libelle_role']) ?>
              </option>
            <?php endwhile; $res->close(); ?>
          </select>
        </div>

        <div class="form-group">
          <label for="id_personnel">Associer à un personnel (optionnel)</label>
          <select id="id_personnel" name="id_personnel" class="input">
            <option value="">— Aucun —</option>
            <?php
              $res = $conn->query("SELECT id_personnel, nom_personnel, prenom_personnel
                                   FROM EntitePersonnel
                                   ORDER BY nom_personnel, prenom_personnel");
              while ($p = $res->fetch_assoc()):
                $sel = ((int)$p['id_personnel'] === (int)$id_personnel_val) ? 'selected' : '';
            ?>
              <option value="<?= (int)$p['id_personnel'] ?>" <?= $sel ?>>
                <?= htmlspecialchars($p['nom_personnel'] . ' ' . $p['prenom_personnel']) ?>
              </option>
            <?php endwhile; $res->close(); ?>
          </select>
        </div>

        <div class="form-group">
          <label for="id_services">Service (optionnel)</label>
          <select id="id_services" name="id_services" class="input">
            <option value="">— Aucun —</option>
            <?php foreach ($services as $s):
              $sel = ((int)$s['id_services'] === (int)$id_service_val) ? 'selected' : '';
            ?>
              <option value="<?= (int)$s['id_services'] ?>" <?= $sel ?>>
                <?= htmlspecialchars($s['nomservice']) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <button type="submit" class="btn btn-primary" style="width:100%;margin-top:4px;">
          Créer le compte
        </button>

        <div style="margin-top:14px;text-align:center;">
          <p class="muted" style="margin:0 0 6px 0;font-size:.85rem;">
            Gérer les utilisateurs :
            <a href="users.php">ouvrir la page des utilisateurs</a>.
          </p>

          <p class="muted" style="margin:0 0 6px 0;font-size:.85rem;">
            Gérer le personnel :
            <a href="personnel.php">ouvrir la page du personnel</a>.
          </p>

          <p class="muted" style="margin:0;font-size:.85rem;">
            Gérer les services :
            <a href="services.php">ouvrir la page des services</a>.
          </p>
        </div>
      </form>

      <p class="footer-note" style="margin-top:10px;">
        <a href="dashboard.php">← Retour au tableau de bord</a>
      </p>
    </div>
  </main>
</body>
</html>