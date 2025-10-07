<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Email invalide.";
    } else {
        $sql = "SELECT u.id_user, u.password_hash, u.is_active,
                       r.id_role, r.libelle_role
                FROM Users u
                JOIN EntiteRole r ON r.id_role = u.id_role
                WHERE u.email = ?";
        $stmt = $conn->prepare($sql);
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $stmt->bind_result($uid, $hash, $active, $rid, $rlabel);

        if ($stmt->fetch() && $active && password_verify($password, $hash)) {
            $_SESSION['user_id']    = $uid;
            $_SESSION['email']      = $email;
            $_SESSION['role_id']    = $rid;
            $_SESSION['role_label'] = $rlabel;
            header('Location: dashboard.php');
            exit;
        } else {
            $error = "Identifiants incorrects ou compte inactif.";
        }
        $stmt->close();
    }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Connexion — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="page-auth theme-light">
  <main class="auth-wrap" style="margin:0 auto;">
    <div class="brand">
      <!-- Logo LPF Clinique -->
      <img src="assets/img/LPFS_logo.png" alt="LPF Clinique" style="height:165px;">
      <h1 style="margin:0;font-size:2rem;">LPF Clinique</h1>
    </div>
    <p class="subtitle">Espace sécurisé — personnels uniquement</p>

    <section class="card">
      <h2 style="margin:0 0 8px;">Connexion</h2>
      <?php if ($error): ?>
        <div class="alert error"><?=htmlspecialchars($error)?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="form-group">
          <label for="email">Email professionnel</label>
          <input class="input" type="email" id="email" name="email" required placeholder="prenom.nom@.....com">
        </div>

        <div class="form-group">
          <label for="password">Mot de passe</label>
          <input class="input" type="password" id="password" name="password" required placeholder="••••••••••••••">
        </div>

        <div class="help-links" style="margin: 6px 0;">
          <a href="#" onclick="alert('Contactez l’administrateur.');return false;">Mot de passe oublié ?</a>
        </div>

        <button class="btn btn-primary" type="submit">Se connecter</button>
      </form>

      <p class="footer-note">Besoin d’aide ? Contact l'IT / admin@lpf.local</p>
    </section>
  </main>
</body>


</html>
