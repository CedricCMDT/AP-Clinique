<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();
require_role('ADMIN');

$search = trim($_GET['search'] ?? '');
$role   = trim($_GET['role'] ?? '');
$statut = trim($_GET['statut'] ?? '');

$users = [];

$sql = "
    SELECT 
        u.id_user,
        u.email,
        u.id_role,
        u.id_personnel,
        u.is_active,
        u.created_at,
        r.libelle_role,
        p.nom_personnel,
        p.prenom_personnel
    FROM Users u
    LEFT JOIN EntiteRole r ON u.id_role = r.id_role
    LEFT JOIN EntitePersonnel p ON u.id_personnel = p.id_personnel
    WHERE 1=1
";

$types = '';
$params = [];

// Recherche texte
if ($search !== '') {
    $sql .= " AND (
        u.email LIKE ?
        OR p.nom_personnel LIKE ?
        OR p.prenom_personnel LIKE ?
        OR CONCAT(p.nom_personnel, ' ', p.prenom_personnel) LIKE ?
    )";
    $searchLike = '%' . $search . '%';
    $types .= 'ssss';
    array_push($params, $searchLike, $searchLike, $searchLike, $searchLike);
}

// Filtre rôle
if ($role !== '') {
    $sql .= " AND u.id_role = ?";
    $types .= 'i';
    $params[] = (int)$role;
}

// Filtre statut
if ($statut !== '') {
    $sql .= " AND u.is_active = ?";
    $types .= 'i';
    $params[] = (int)$statut;
}

$sql .= " ORDER BY u.id_user DESC";

$stmt = $conn->prepare($sql);

if (!empty($params)) {
    $stmt->bind_param($types, ...$params);
}

$stmt->execute();
$res = $stmt->get_result();

while ($row = $res->fetch_assoc()) {
    $users[] = $row;
}
$stmt->close();

// Liste des rôles pour le filtre
$roles = [];
if ($res = $conn->query("SELECT id_role, libelle_role FROM EntiteRole ORDER BY libelle_role")) {
    while ($row = $res->fetch_assoc()) {
        $roles[] = $row;
    }
    $res->close();
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Gestion des utilisateurs — LPF Clinique</title>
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

    .filters{
      display:grid;
      grid-template-columns:2fr 1fr 1fr auto auto;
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

    .top-actions{
      margin-top:14px;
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

    .badge-active{
      background:#ecfdf3;
      color:#15803d;
    }

    .badge-inactive{
      background:#fef2f2;
      color:#b91c1c;
    }

    @media (max-width:980px){
      .filters{
        grid-template-columns:1fr;
      }
    }
  </style>
</head>
<body class="page-auth theme-light">

<div class="page-wrap">
  <div class="card">
    <h2>Gestion des utilisateurs</h2>

    <form method="get" action="users.php" class="filters">
      <div class="field">
        <label for="search">Recherche</label>
        <input
          type="text"
          id="search"
          name="search"
          placeholder="Nom, prénom, email..."
          value="<?= htmlspecialchars($search) ?>">
      </div>

      <div class="field">
        <label for="role">Rôle</label>
        <select id="role" name="role">
          <option value="">— Tous —</option>
          <?php foreach ($roles as $r): ?>
            <option value="<?= (int)$r['id_role'] ?>" <?= ((string)$role === (string)$r['id_role']) ? 'selected' : '' ?>>
              <?= htmlspecialchars($r['libelle_role']) ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>

      <div class="field">
        <label for="statut">Statut</label>
        <select id="statut" name="statut">
          <option value="">— Tous —</option>
          <option value="1" <?= $statut === '1' ? 'selected' : '' ?>>Actif</option>
          <option value="0" <?= $statut === '0' ? 'selected' : '' ?>>Inactif</option>
        </select>
      </div>

      <button type="submit" class="btn btn-primary">Filtrer</button>
      <a href="users.php" class="btn btn-secondary">Réinitialiser</a>
    </form>

    <div class="top-actions">
      <a href="signup.php" class="btn btn-primary btn-small">Créer un utilisateur</a>
    </div>
  </div>

  <div class="card">
    <h2>Liste des utilisateurs</h2>

    <div class="table-wrap">
      <table>
        <thead>
          <tr>
            <th>ID</th>
            <th>Nom complet</th>
            <th>Email</th>
            <th>Rôle</th>
            <th>Personnel lié</th>
            <th>Statut</th>
            <th>Date création</th>
            <th>Actions</th>
          </tr>
        </thead>
        <tbody>
        <?php if (empty($users)): ?>
          <tr>
            <td colspan="8">Aucun utilisateur trouvé.</td>
          </tr>
        <?php else: ?>
          <?php foreach ($users as $user): ?>
            <tr>
              <td>#<?= (int)$user['id_user'] ?></td>
              <td>
                <?=
                  htmlspecialchars(
                    trim(($user['nom_personnel'] ?? '') . ' ' . ($user['prenom_personnel'] ?? ''))
                  ) ?: '—'
                ?>
              </td>
              <td><?= htmlspecialchars($user['email']) ?></td>
              <td><?= htmlspecialchars($user['libelle_role'] ?? '—') ?></td>
              <td><?= !empty($user['id_personnel']) ? 'Oui' : 'Non' ?></td>
              <td>
                <?php if ((int)$user['is_active'] === 1): ?>
                  <span class="badge badge-active">Actif</span>
                <?php else: ?>
                  <span class="badge badge-inactive">Inactif</span>
                <?php endif; ?>
              </td>
              <td><?= htmlspecialchars($user['created_at'] ?? '—') ?></td>
              <td>
                <div class="actions">
                  <a href="user_edit.php?id=<?= (int)$user['id_user'] ?>" class="btn btn-secondary btn-small">Modifier</a>
                  <a href="user_delete_confirm.php?id=<?= (int)$user['id_user'] ?>" class="btn btn-danger btn-small">Supprimer</a>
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