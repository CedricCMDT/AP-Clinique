<?php
require_once '../includes/db.php';
require_once '../includes/auth.php'; // démarre la session

/* -------- Captcha -------- */
function make_captcha(): array {
    $a = random_int(2, 9);
    $b = random_int(2, 9);
    $op = random_int(0, 1) ? '+' : '-';
    if ($op === '-' && $b > $a) { [$a, $b] = [$b, $a]; }
    $_SESSION['captcha_answer'] = ($op === '+') ? ($a + $b) : ($a - $b);
    $_SESSION['captcha_time']   = time();
    // on garde l’énoncé pour l’affichage
    $_SESSION['captcha_prompt'] = "$a $op $b = ?";
    return [$a, $op, $b];
}

$error = '';
$email = '';

/* -------- POST -------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email      = trim($_POST['email'] ?? '');
    $password   = $_POST['password'] ?? '';
    $captcha_in = trim($_POST['captcha'] ?? '');

    // captcha expiré (>10 min) ?
    $expired = empty($_SESSION['captcha_time']) || (time() - $_SESSION['captcha_time'] > 600);

    // 1) Vérif captcha (ne PAS régénérer avant la vérif)
    if ($expired) {
        $error = "Captcha expiré. Veuillez réessayer.";
        make_captcha();
    } elseif ($captcha_in === '' || !preg_match('/^-?\d+$/', $captcha_in)) {
        $error = "Captcha invalide.";
        make_captcha();
    } else {
        $ok_captcha = ((int)$captcha_in === (int)($_SESSION['captcha_answer'] ?? PHP_INT_MIN));
        if (!$ok_captcha) {
            $error = "Captcha incorrect.";
            make_captcha();
        }
    }

    // 2) Si captcha OK → auth
    if (!$error) {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $error = "Email invalide.";
            make_captcha();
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
                unset($_SESSION['captcha_answer'], $_SESSION['captcha_time'], $_SESSION['captcha_prompt']);
                $_SESSION['user_id']    = $uid;
                $_SESSION['email']      = $email;
                $_SESSION['role_id']    = $rid;
                $_SESSION['role_label'] = $rlabel;
                header('Location: dashboard.php');
                exit;
            } else {
                $error = "Identifiants incorrects ou compte inactif.";
                make_captcha();
            }
            $stmt->close();
        }
    }
/* -------- GET -------- */
} else {
    // premier affichage → on génère un captcha
    make_captcha();
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Connexion — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .captcha-box{display:flex;align-items:center;gap:15px}
    .captcha-chip{background:#e9f2ff;border:1px solid #cfe1ff;color:#114aa4;padding:6px 15px;border-radius:15px;font-weight:700}
  </style>
</head>
<body class="page-auth theme-light">
  <main class="auth-wrap" style="margin:0 auto;">
    <div class="brand" style="text-align:center">
      <img src="assets/img/LPFS_logo.png" alt="LPF Clinique" style="height:165px;">
      <h1 style="margin:0;font-size:2rem;">LPF Clinique</h1>
    </div>
    <p class="subtitle" style="text-align:center">Espace sécurisé — personnels uniquement</p>

    <section class="card" style="max-width:420px;margin:0 auto;">
      <h2 style="margin:0 0 8px;">Connexion</h2>
      <?php if ($error): ?>
        <div class="alert error"><?=htmlspecialchars($error)?></div>
      <?php endif; ?>

      <form method="post" autocomplete="off">
        <div class="form-group">
          <label for="email">Email professionnel</label>
          <input class="input" type="email" id="email" name="email" required placeholder="prenom.nom@.....com"
                 value="<?=htmlspecialchars($email)?>">
        </div>

        <div class="form-group">
          <label for="password">Mot de passe</label>
          <input class="input" type="password" id="password" name="password" required placeholder="••••••••••••••">
        </div>

        <div class="form-group">
          <label for="captcha">Vérification anti-robot</label>
          <div class="captcha-box">
            <span class="captcha-chip"><?=htmlspecialchars($_SESSION['captcha_prompt'] ?? '…')?></span>
            <input class="input" type="text" id="captcha" name="captcha" inputmode="numeric" pattern="-?\d+" required placeholder="réponse">
          </div>
          <small class="muted">Le calcul change à chaque tentative. Expire au bout de 10 minutes.</small>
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
