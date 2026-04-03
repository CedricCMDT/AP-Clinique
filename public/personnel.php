<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

$search = trim($_GET['search'] ?? '');
$role   = trim($_GET['role'] ?? '');

$error = '';
$ok = false;

// valeurs du formulaire de création
$nom_val = '';
$prenom_val = '';
$role_personnel_val = '';

// création d'un personnel
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nom_personnel    = trim($_POST['nom_personnel'] ?? '');
    $prenom_personnel = trim($_POST['prenom_personnel'] ?? '');
    $role_personnel   = (int)($_POST['role_personnel'] ?? 0);

    $nom_val = $nom_personnel;
    $prenom_val = $prenom_personnel;
    $role_personnel_val = $role_personnel;

    if ($nom_personnel === '' || $prenom_personnel === '') {
        $error = "Le nom et le prénom sont obligatoires.";
    } elseif ($role_personnel <= 0) {
        $error = "Choisis un rôle pour le personnel.";
    } else {
        $stmt = $conn->prepare("
            INSERT INTO EntitePersonnel (nom_personnel, prenom_personnel, role_personnel)
            VALUES (?, ?, ?)
        ");
        $stmt->bind_param("ssi", $nom_personnel, $prenom_personnel, $role_personnel);
        $ok = $stmt->execute();
        $stmt->close();

        if ($ok) {
            $nom_val = '';
            $prenom_val = '';
            $role_personnel_val = '';
        } else {
            $error = "Erreur lors de la création du personnel.";
        }
    }
}

$personnels = [];

$sql = "
    SELECT 
        p.id_personnel,
        p.nom_personnel,
        p.prenom_personnel,
        p.role_personnel,
        CASE 
            WHEN u.id_user IS NOT NULL THEN 1
            ELSE 0
        END AS has_account
    FROM EntitePersonnel p
    LEFT JOIN Users u ON u.id_personnel = p.id_personnel
    WHERE 1=1
";

$types = '';
$params = [];

// recherche
if ($search !== '') {
    $sql .= " AND (
        p.nom_personnel LIKE ?
        OR p.prenom_personnel LIKE ?
        OR CONCAT(p.nom_personnel, ' ', p.prenom_personnel) LIKE ?
    )";
    $searchLike = '%' . $search . '%';
    $types .= 'sss';
    array_push($params, $searchLike, $searchLike, $searchLike);
}

// filtre rôle
if ($role !== '') {
    $sql .= " AND p.role_personnel = ?";
    $types .= 'i';
    $params[] = (int)$role;
}

$sql .= " ORDER BY p.nom_personnel ASC, p.prenom_personnel ASC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$res = $stmt->get_result();

while ($row = $res->fetch_assoc()) {
    $personnels[] = $row;
}
$stmt->close();
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Gestion du personnel — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .page-wrap{
      max-width:1200px;
      margin:40px auto;
      padding:0 20px;
    }

    .card{
      background:#fff;
      border:1px solid #d9dee8;
      border-radius:18px;
      padding:28px;
      box-shadow:0 4px 18px rgba(0,0,0,.04);
      margin-bottom:24px;
    }

    .card h2{
      margin-top:0;
      margin-bottom:24px;
      font-size:1.3rem;
    }

    .create-grid{
      display:grid;
      grid-template-columns:1.2fr 1.2fr 1fr auto;
      gap:16px;
      align-items:end;
    }

    .filters{
      display:grid;
      grid-template-columns:2fr 1fr auto auto;
      gap:16px;
      align-items:end;
    }

    .field label{
      display:block;
      margin-bottom:8px;
      color:#4a5568;
      font-size:14px;
    }

    .field input,
    .field select{
      width:100%;
      height:48px;
      border:1px solid #cfd7e3;
      border-radius:12px;
      padding:0 14px;
      font-size:15px;
      background:#fff;
      box-sizing:border-box;
    }

    .btn{
      display:inline-flex;
      align-items:center;
      justify-content:center;
      min-height:48px;
      padding:0 18px;
      border-radius:12px;
      border:1px solid transparent;
      text-decoration:none;
      font-weight:600;
      cursor:pointer;
      transition:.15s ease;
    }

    .btn-primary{
      background:#3b82f6;
      color:#fff;
    }

    .btn-primary:hover{
      background:#2563eb;
    }

    .btn-secondary{
      background:#fff;
      color:#1f2937;
      border-color:#cfd7e3;
    }

    .btn-secondary:hover{
      background:#f8fafc;
    }

    .btn-danger{
      background:#fff;
      color:#dc2626;
      border-color:#f0b4b4;
    }

    .btn-danger:hover{
      background:#fff5f5;
    }

    .btn-small{
      min-height:40px;
      padding:0 14px;
      border-radius:10px;
      font-size:14px;
    }

    .table-wrap{
      overflow-x:auto;
    }

    table{
      width:100%;
      border-collapse:collapse;
    }

    thead th{
      text-align:left;
      padding:14px 10px;
      border-bottom:1px solid #e5e7eb;
      color:#4b5563;
      font-size:15px;
    }

    tbody td{
      padding:16px 10px;
      border-bottom:1px solid #edf0f5;
      vertical-align:middle;
    }

    .actions{
      display:flex;
      gap:10px;
      flex-wrap:wrap;
    }

    .back-link{
      display:inline-block;
      margin-top:12px;
      color:#2563eb;
      text-decoration:none;
    }

    .badge{
      display:inline-block;
      padding:6px 10px;
      border-radius:999px;
      font-size:13px;
      font-weight:600;
    }

    .badge-yes{
      background:#ecfdf3;
      color:#15803d;
    }

    .badge-no{
      background:#fef2f2;
      color:#b91c1c;
    }

    .alert{
      border-radius:12px;
      padding:14px 16px;
      margin-bottom:18px;
    }

    .alert.error{
      background:#fef2f2;
      color:#991b1b;
      border:1px solid #fecaca;
    }

    .alert.success{
      background:#ecfdf3;
      color:#166534;
      border:1px solid #bbf7d0;
    }

    @media (max-width:980px){
      .filters,
      .create-grid{
        grid-template-columns:1fr;
      }
    }
  </style>
</head>
<body class="page-auth theme-light">

<div class="page-wrap">
  <div class="card">
    <h2>Créer un personnel</h2>

    <?php if ($error): ?>
      <div class="alert error"><?= htmlspecialchars($error) ?></div>
    <?php endif; ?>

    <?php if ($ok): ?>
      <div class="alert success">Le personnel a bien été créé.</div>
    <?php endif; ?>

    <form method="post" class="create-grid" autocomplete="off">
      <div class="field">
        <label for="nom_personnel">Nom</label>
        <input
          type="text"
          id="nom_personnel"
          name="nom_personnel"
          value="<?= htmlspecialchars($nom_val) ?>"
          required>
      </div>

      <div class="field">
        <label for="prenom_personnel">Prénom</label>
        <input
          type="text"
          id="prenom_personnel"
          name="prenom_personnel"
          value="<?= htmlspecialchars($prenom_val) ?>"
          required>
      </div>

      <div class="field">
        <label for="role_personnel">Rôle du personnel</label>
        <select id="role_personnel" name="role_personnel" required>
          <option value="">— Choisir —</option>
          <option value="1" <?= (string)$role_personnel_val === '1' ? 'selected' : '' ?>>Admin</option>
          <option value="2" <?= (string)$role_personnel_val === '2' ? 'selected' : '' ?>>Secrétaire</option>
          <option value="3" <?= (string)$role_personnel_val === '3' ? 'selected' : '' ?>>Médecin</option>
          <option value="4" <?= (string)$role_personnel_val === '4' ? 'selected' : '' ?>>Autre</option>
        </select>
      </div>

      <button type="submit" class="btn btn-primary">Ajouter</button>
    </form>
  </div>

  <div class="card">
    <h2>Liste du personnel</h2>

    <form method="get" action="personnel.php" class="filters">
      <div class="field">
        <label for="search">Recherche</label>
        <input
          type="text"
          id="search"
          name="search"
          placeholder="Nom, prénom..."
          value="<?= htmlspecialchars($search) ?>">
      </div>

      <div class="field">
        <label for="role">Rôle du personnel</label>
        <select id="role" name="role">
          <option value="">— Tous —</option>
          <option value="1" <?= $role === '1' ? 'selected' : '' ?>>Admin</option>
          <option value="2" <?= $role === '2' ? 'selected' : '' ?>>Secrétaire</option>
          <option value="3" <?= $role === '3' ? 'selected' : '' ?>>Médecin</option>
          <option value="4" <?= $role === '4' ? 'selected' : '' ?>>Autre</option>
        </select>
      </div>

      <button type="submit" class="btn btn-primary">Filtrer</button>
      <a href="personnel.php" class="btn btn-secondary">Réinitialiser</a>
    </form>

    <div class="table-wrap" style="margin-top:20px;">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Nom</th>
            <th>Prénom</th>
            <th>Rôle</th>
            <th>Compte utilisateur</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($personnels)): ?>
          <tr>
            <td colspan="6">Aucun personnel trouvé.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($personnels as $personnel): ?>
            <tr>
              <td>#<?= (int)$personnel['id_personnel'] ?></td>
              <td><?= htmlspecialchars($personnel['nom_personnel']) ?></td>
              <td><?= htmlspecialchars($personnel['prenom_personnel']) ?></td>
              <td>
                <?php
                  switch ((int)$personnel['role_personnel']) {
                    case 1: echo 'Admin'; break;
                    case 2: echo 'Secrétaire'; break;
                    case 3: echo 'Médecin'; break;
                    case 4: echo 'Autre'; break;
                    default: echo '—';
                  }
                ?>
              </td>
              <td>
                <?php if ((int)$personnel['has_account'] === 1): ?>
                  <span class="badge badge-yes">Oui</span>
                <?php else: ?>
                  <span class="badge badge-no">Non</span>
                <?php endif; ?>
              </td>
              <td>
                <div class="actions">
                  <a href="personnel_edit.php?id=<?= (int)$personnel['id_personnel'] ?>" class="btn btn-secondary btn-small">Modifier</a>
                  <a href="personnel_delete_confirm.php?id=<?= (int)$personnel['id_personnel'] ?>" class="btn btn-danger btn-small">Supprimer</a>
                </div>
              </td>
            </tr>
          <?php endforeach; ?>
        <?php endif; ?>
        </tbody>
      </table>
    </div>

    <a href="dashboard.php" class="back-link">← Retour au tableau de bord</a>
  </div>
</div>

</body>
</html>