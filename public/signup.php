<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

$error=''; $ok=false;

if ($_SERVER['REQUEST_METHOD']==='POST') {
    $email        = trim($_POST['email'] ?? '');
    $pwd          = $_POST['password'] ?? '';
    $id_role      = (int)($_POST['id_role'] ?? 0);
    $id_personnel = strlen($_POST['id_personnel'] ?? '') ? (int)$_POST['id_personnel'] : null;

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide.";
    } elseif (strlen($pwd) < 8) {
        $error = "Mot de passe trop court (8+).";
    } elseif ($id_role <= 0) {
        $error = "Choisis un rôle.";
    } else {
        $stmt = $conn->prepare("SELECT 1 FROM Users WHERE email=?");
        $stmt->bind_param("s",$email);
        $stmt->execute();
        $stmt->store_result();
        if ($stmt->num_rows) $error = "Email déjà utilisé.";
        $stmt->close();

        if (!$error) {
            $hash = password_hash($pwd, PASSWORD_DEFAULT);
            $sql = "INSERT INTO Users (email, password_hash, id_role, id_personnel)
                    VALUES (?,?,?,?)";
            $stmt = $conn->prepare($sql);
            $stmt->bind_param("ssii", $email, $hash, $id_role, $id_personnel);
            $ok = $stmt->execute();
            $stmt->close();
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
<body class="page-auth">
  <main class="card">
    <h1>Nouveau compte (ADMIN)</h1>
    <?php if ($error): ?><div class="alert error"><?=$error?></div><?php endif; ?>
    <?php if ($ok): ?><div class="alert success">Compte créé.</div><?php endif; ?>

    <form method="post" autocomplete="off">
      <label>Email</label>
      <input type="email" name="email" required>

      <label>Mot de passe</label>
      <input type="password" name="password" required minlength="8">

      <label>Rôle</label>
      <select name="id_role" required>
        <?php
          $res = $conn->query("SELECT id_role, libelle_role FROM EntiteRole ORDER BY libelle_role");
          while ($r = $res->fetch_assoc()) {
            echo '<option value="'.$r['id_role'].'">'.htmlspecialchars($r['libelle_role']).'</option>';
          }
        ?>
      </select>

      <label>Associer à un personnel (optionnel)</label>
      <select name="id_personnel">
        <option value="">— Aucun —</option>
        <?php
          $res = $conn->query("SELECT id_personnel, nom_personnel, prenom_personnel FROM EntitePersonnel ORDER BY nom_personnel");
          while ($p = $res->fetch_assoc()) {
            echo '<option value="'.$p['id_personnel'].'">'.htmlspecialchars($p['nom_personnel'].' '.$p['prenom_personnel']).'</option>';
          }
        ?>
      </select>

      <button type="submit">Créer</button>
    </form>
    <p><a href="dashboard.php">← Retour</a></p>
  </main>
</body>
</html>
