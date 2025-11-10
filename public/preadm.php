<?php
/*==========================================
  PRE-ADMISSION — Wizard 4 étapes
  Schéma attendu (résumé) :
   - Patient(num_secu CHAR(15) UNIQUE, civilite, …)
   - PreAdmission(id_preadm PK, num_secu FK, id_medecin FK, id_type_hosp FK,
                  id_chambre? FK, date_hospitalisation, heure_intervention,
                  id_personne_conf FK, id_personne_prev FK, statut)
   - Personne(id_personne PK, nom, prenom, telephone, numadresse?, rue, ville, cp, email?)
   - PersAPrevenir(num_secu FK, id_personne FK)
   - PersConfiance(num_secu FK, id_personne FK)
   - Documents(num_secu PK/FK, carte_identite BLOB, carte_vitale BLOB, …)
===========================================*/
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();

/* ----------------- Helpers ----------------- */
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function only_digits($s){ return preg_replace('/\D+/', '', (string)$s); }
function tel_fr_ok($t){ return (bool)preg_match('/^[0-9]{10}$/', only_digits($t)); }
function nir_norm($nir){ return preg_replace('/\s+/', '', (string)$nir); }

/** Valide NIR (15 chiffres) + clé 97 + cohérence civilité/mois-année */
function nir_is_valid($nir_raw, $civilite_code, $dob, &$err=null){
  $nir = nir_norm($nir_raw);
  if (!preg_match('/^[0-9]{15}$/', $nir)) { $err='format (15 chiffres)'; return false; }

  $n13 = substr($nir,0,13); $cle=(int)substr($nir,13,2);
  $mod=0; for($i=0;$i<13;$i++){ $mod = ($mod*10 + (int)$n13[$i]) % 97; }
  $calc = 97 - $mod; if ($calc===97) $calc=0;
  if ($calc!==$cle){ $err='clé 97'; return false; }

  $sex_expected = 0;
  $c = strtoupper(trim($civilite_code));
  if ($c==='M') $sex_expected=1;
  if ($c==='MME'||$c==='MLE'||$c==='F') $sex_expected=2;
  if ($sex_expected && (int)$n13[0]!==$sex_expected){ $err='civilité'; return false; }

  $d = DateTime::createFromFormat('Y-m-d', $dob);
  if(!$d){ $err='date naissance'; return false; }
  if (substr($n13,1,2)!==$d->format('y') || substr($n13,3,2)!==$d->format('m')){
    $err='année/mois naissance'; return false;
  }
  return true;
}

function v($step, $name, $default=''){
  return h($_SESSION['preadm'][$step][$name] ?? $default);
}

/* ----------------- État wizard ----------------- */
if (!isset($_SESSION['preadm'])) {
  $_SESSION['preadm'] = ['s1'=>[], 's2'=>[], 's3'=>[]];
}
$step   = max(1, min(4, (int)($_GET['step'] ?? 1)));
$errors = [];

/* ----------------- Listes ----------------- */
$types = $chambres = $civilites = $medecins = [];

if ($res = $conn->query("SELECT id_type_hosp, libelle FROM TypeHospitalisation ORDER BY libelle")) {
  while ($x = $res->fetch_assoc()) $types[] = $x; $res->close();
}
if ($res = $conn->query("SELECT id_chambre, double_chambre FROM Chambre ORDER BY id_chambre")) {
  while ($x = $res->fetch_assoc()) $chambres[] = $x; $res->close();
}
if ($res = $conn->query("SELECT code_civilite, libelle FROM Civilite ORDER BY libelle")) {
  while ($x = $res->fetch_assoc()) $civilites[] = $x; $res->close();
}
if ($res = $conn->query("SELECT id_medecin FROM EntiteMedecin ORDER BY id_medecin")) {
  while ($x = $res->fetch_assoc()) $medecins[] = $x; $res->close();
}

/* ----------------- POST handler ----------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

  if (isset($_POST['nav_prev'])) {
    header('Location: preadm.php?step=' . max(1, $step-1));
    exit;
  }

  /* Étape 1 : Hospitalisation */
  if ($step === 1) {
    $d = [
      'date_hospitalisation' => trim($_POST['date_hospitalisation'] ?? ''),
      'heure_intervention'   => trim($_POST['heure_intervention'] ?? ''),
      'id_medecin'           => (int)($_POST['id_medecin'] ?? 0),
      'id_type_hosp'         => (int)($_POST['id_type_hosp'] ?? 0),
      'id_chambre'           => strlen($_POST['id_chambre'] ?? '') ? (int)$_POST['id_chambre'] : null,
    ];
    if (!$d['date_hospitalisation'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $d['date_hospitalisation'])) $errors[]="Date d'hospitalisation invalide";
    if ($d['heure_intervention'] && !preg_match('/^\d{2}:\d{2}$/',$d['heure_intervention'])) $errors[]="Heure d'intervention invalide";
    if ($d['id_medecin']<=0)   $errors[]="Choisir un médecin";
    if ($d['id_type_hosp']<=0) $errors[]="Choisir un type d'hospitalisation";

    if (!$errors){ $_SESSION['preadm']['s1']=$d; header('Location: preadm.php?step=2'); exit; }
  }

  /* Étape 2 : Patient + Personnes */
  if ($step === 2) {
    $F = fn($k)=>trim($_POST[$k] ?? '');
    $d = [
      'civilite'=>$F('civilite'),'nom_naissance'=>$F('nom_naissance'),'nom_epouse'=>$F('nom_epouse'),
      'prenom'=>$F('prenom'),'date_naissance'=>$F('date_naissance'),'adresse'=>$F('adresse'),
      'cp'=>$F('cp'),'ville'=>$F('ville'),'email'=>$F('email'),'telephone'=>$F('telephone'),
      // prévenir
      'prev_nom'=>$F('nomcontact'),'prev_prenom'=>$F('prenomcontact'),'prev_tel'=>$F('telephonecontact'),
      'prev_num'=>$F('numadresse_contact'),'prev_rue'=>$F('rueadresse_contact'),'prev_ville'=>$F('villeadresse_contact'),'prev_cp'=>$F('cpadresse_contact'),
      // confiance
      'conf_nom'=>$F('nomconf'),'conf_prenom'=>$F('prenomconf'),'conf_tel'=>$F('telephoneconf'),
      'conf_num'=>$F('numadresse_persconf'),'conf_rue'=>$F('rueadresse_persconf'),'conf_ville'=>$F('villeadresse_persconf'),'conf_cp'=>$F('cpadresse_persconf'),
    ];

    if (!$d['civilite']) $errors[]="Civilité requise";
    if (!$d['nom_naissance']||!$d['prenom']) $errors[]="Nom/prénom requis";
    if (!$d['date_naissance']||!preg_match('/^\d{4}-\d{2}-\d{2}$/',$d['date_naissance'])) $errors[]="Date naissance invalide";
    if (!$d['adresse']||!$d['cp']||!$d['ville']) $errors[]="Adresse complète requise";
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[]="Email invalide";
    if ($d['telephone'] && !tel_fr_ok($d['telephone'])) $errors[]="Téléphone patient invalide (10 chiffres)";
    if (!$d['prev_nom']||!$d['prev_prenom']||!tel_fr_ok($d['prev_tel'])) $errors[]="Personne à prévenir : nom/prénom/téléphone requis";
    if (!$d['conf_nom']||!$d['conf_prenom']||!tel_fr_ok($d['conf_tel'])) $errors[]="Personne de confiance : nom/prénom/téléphone requis";

    if (!$errors){ $_SESSION['preadm']['s2']=$d; header('Location: preadm.php?step=3'); exit; }
  }

  /* Étape 3 : Couverture sociale (NIR) */
  if ($step === 3) {
    $d = [
      'organisme_ss'=>trim($_POST['organisme_ss'] ?? ''),
      'num_secu'=>trim($_POST['num_secu'] ?? ''),
      'patient_est_assure'=>(int)($_POST['patient_est_assure'] ?? -1),
      'patient_en_ald'=>(int)($_POST['patient_en_ald'] ?? -1),
      'nom_mutuelle'=>trim($_POST['nom_mutuelle'] ?? ''),
      'num_adherent'=>trim($_POST['num_adherent'] ?? ''),
    ];
    if (!$d['organisme_ss']) $errors[]="Organisme de sécu requis";
    if ($d['patient_est_assure']<0 || $d['patient_en_ald']<0) $errors[]="Champs assuré/ALD requis";

    $s2 = $_SESSION['preadm']['s2'] ?? [];
    $nir_err=null;
    if (!nir_is_valid($d['num_secu'], $s2['civilite'] ?? '', $s2['date_naissance'] ?? '', $nir_err)) {
      $errors[]="Numéro de sécu invalide : $nir_err";
    }

    if (!$errors){ $_SESSION['preadm']['s3']=$d; header('Location: preadm.php?step=4'); exit; }
  }

  /* Étape 4 : Uploads + INSERTS */
  if ($step === 4) {
    $s1=$_SESSION['preadm']['s1'] ?? [];
    $s2=$_SESSION['preadm']['s2'] ?? [];
    $s3=$_SESSION['preadm']['s3'] ?? [];

    $blob = function($name){
      return (isset($_FILES[$name]) && is_uploaded_file($_FILES[$name]['tmp_name']))
        ? file_get_contents($_FILES[$name]['tmp_name'])
        : null;
    };
    $ci=$blob('carte_identite'); $vit=$blob('carte_vitale'); $mut=$blob('carte_mutuelle');
    $livr=$blob('livret_famille'); $aut=$blob('autorisation_soin'); $dec=$blob('decision_juge');

    try{
      mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
      $conn->begin_transaction();

      // Normalisations côté patient
      foreach (['nom_naissance','nom_epouse','prenom','adresse','ville','email'] as $k) {
        if (isset($s2[$k])) $s2[$k]=substr($s2[$k],0,160);
      }
      $s2['cp']=substr($s2['cp'],0,5);
      $s2['telephone']=substr(only_digits($s2['telephone']),0,10);

      // Upsert Patient (par num_secu)
      $st=$conn->prepare("SELECT 1 FROM Patient WHERE num_secu=?");
      $st->bind_param("s",$s3['num_secu']); $st->execute(); $st->store_result();
      $exists=(bool)$st->num_rows; $st->close();

      if ($exists){
        $sql="UPDATE Patient SET civilite=?, nom_naissance=?, nom_epouse=?, prenom=?, date_naissance=?,
              adresse=?, cp=?, ville=?, email=?, telephone=? WHERE num_secu=?";
        $st=$conn->prepare($sql);
        $st->bind_param(
          "sssssssssss",
          $s2['civilite'],$s2['nom_naissance'],$s2['nom_epouse'],$s2['prenom'],$s2['date_naissance'],
          $s2['adresse'],$s2['cp'],$s2['ville'],$s2['email'],$s2['telephone'],$s3['num_secu']
        );
        $st->execute(); $st->close();
      } else {
        $sql="INSERT INTO Patient
              (num_secu,civilite,nom_naissance,nom_epouse,prenom,date_naissance,adresse,cp,ville,email,telephone)
              VALUES (?,?,?,?,?,?,?,?,?,?,?)";
        $st=$conn->prepare($sql);
        $st->bind_param(
          "sssssssssss",
          $s3['num_secu'],$s2['civilite'],$s2['nom_naissance'],$s2['nom_epouse'],$s2['prenom'],
          $s2['date_naissance'],$s2['adresse'],$s2['cp'],$s2['ville'],$s2['email'],$s2['telephone']
        );
        $st->execute(); $st->close();
      }

      // Upsert CouvertureSociale (clé = num_secu UNIQUE)
      $sql="INSERT INTO CouvertureSociale
            (num_secu,organisme_ss,patient_est_assure,patient_en_ald,nom_mutuelle,num_adherent)
            VALUES (?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
              organisme_ss=VALUES(organisme_ss),
              patient_est_assure=VALUES(patient_est_assure),
              patient_en_ald=VALUES(patient_en_ald),
              nom_mutuelle=VALUES(nom_mutuelle),
              num_adherent=VALUES(num_adherent)";
      $st=$conn->prepare($sql);
      $st->bind_param("ssiiss",
        $s3['num_secu'],$s3['organisme_ss'],$s3['patient_est_assure'],$s3['patient_en_ald'],$s3['nom_mutuelle'],$s3['num_adherent']
      );
      $st->execute(); $st->close();

      // Insert Personne x2 + liaisons
      $ins_personne=function($n,$p,$t,$num,$rue,$ville,$cp) use($conn){
        $sql="INSERT INTO Personne (nom,prenom,telephone,numadresse,rue,ville,cp,email)
              VALUES (?,?,?,?,?,?,?,NULL)";
        $st=$conn->prepare($sql);
        $num = strlen($num)? (int)$num : null;
        $t = substr(only_digits($t),0,10);
        $st->bind_param("sssisss", $n,$p,$t,$num,$rue,$ville,$cp);
        $st->execute(); $id=$st->insert_id; $st->close();
        return $id;
      };
      $id_prev=$ins_personne($s2['prev_nom'],$s2['prev_prenom'],$s2['prev_tel'],$s2['prev_num'],$s2['prev_rue'],$s2['prev_ville'],$s2['prev_cp']);
      $id_conf=$ins_personne($s2['conf_nom'],$s2['conf_prenom'],$s2['conf_tel'],$s2['conf_num'],$s2['conf_rue'],$s2['conf_ville'],$s2['conf_cp']);

      $st=$conn->prepare("INSERT INTO PersAPrevenir (num_secu,id_personne) VALUES (?,?)");
      $st->bind_param("si",$s3['num_secu'],$id_prev); $st->execute(); $st->close();
      $st=$conn->prepare("INSERT INTO PersConfiance (num_secu,id_personne) VALUES (?,?)");
      $st->bind_param("si",$s3['num_secu'],$id_conf); $st->execute(); $st->close();

      // PreAdmission (2 variantes)
      if (empty($s1['id_chambre'])){
        $sql="INSERT INTO PreAdmission
              (num_secu,id_medecin,id_type_hosp,date_hospitalisation,heure_intervention,id_personne_conf,id_personne_prev,statut)
              VALUES (?,?,?,?,?,?,?,'EN_COURS')";
        $st=$conn->prepare($sql);
        $st->bind_param("siissii",
          $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],
          $s1['date_hospitalisation'],$s1['heure_intervention'],$id_conf,$id_prev
        );
      } else {
        $sql="INSERT INTO PreAdmission
              (num_secu,id_medecin,id_type_hosp,id_chambre,date_hospitalisation,heure_intervention,id_personne_conf,id_personne_prev,statut)
              VALUES (?,?,?,?,?,?,?,?,'EN_COURS')";
        $st=$conn->prepare($sql);
        $st->bind_param("siiissii",
          $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],$s1['id_chambre'],
          $s1['date_hospitalisation'],$s1['heure_intervention'],$id_conf,$id_prev
        );
      }
      $st->execute(); $st->close();

      /* 5) Documents (ligne unique par num_secu) */
      if ($blob_ci || $blob_vit || $blob_mut || $blob_livr || $blob_aut || $blob_dec) {
          $sql = "INSERT INTO Documents
                  (num_secu, carte_identite, carte_vitale, carte_mutuelle, livret_famille, autorisation_soin, decision_juge)
                  VALUES (?,?,?,?,?,?,?)
                  ON DUPLICATE KEY UPDATE
                    carte_identite=VALUES(carte_identite),
                    carte_vitale=VALUES(carte_vitale),
                    carte_mutuelle=VALUES(carte_mutuelle),
                    livret_famille=VALUES(livret_famille),
                    autorisation_soin=VALUES(autorisation_soin),
                    decision_juge=VALUES(decision_juge)";

          $st = $conn->prepare($sql);

          // IMPORTANT : bind_param attend des variables (par référence), pas des index de tableau.
          $numSecu = $s3['num_secu'];
          $a = $blob_ci;  $b = $blob_vit;  $c = $blob_mut;
          $d = $blob_livr; $e = $blob_aut; $f = $blob_dec;

          // 1 string + 6 blobs
          $st->bind_param("sbbbbbb", $numSecu, $a, $b, $c, $d, $e, $f);

          // Indices de send_long_data : 0-based → 1..6 pour les 6 blobs
          if ($a !== null) $st->send_long_data(1, $a);
          if ($b !== null) $st->send_long_data(2, $b);
          if ($c !== null) $st->send_long_data(3, $c);
          if ($d !== null) $st->send_long_data(4, $d);
          if ($e !== null) $st->send_long_data(5, $e);
          if ($f !== null) $st->send_long_data(6, $f);

          $st->execute();
          $st->close();
      }


      $conn->commit();
      unset($_SESSION['preadm']);
      header('Location: preadm_success.php');
      exit;

    } catch(Throwable $e){
      $conn->rollback();
      $errors[]="Erreur enregistrement : ".$e->getMessage();
      $step=4;
    }
  }
}

/* ----------------- Vue ----------------- */
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title>Pré-admission — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .progress{display:flex;gap:10px;justify-content:center;margin:8px 0 16px}
    .pill{display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;border:1px solid #d0d7de;background:#f6f8fa;color:#3b4754;font-weight:600}
    .pill .n{width:24px;height:24px;border-radius:50%;display:grid;place-items:center;border:2px solid #cfe1ff;background:#e9f2ff;color:#114aa4;font-weight:700}
    .pill.active{background:#e9f2ff;border-color:#cfe1ff;color:#114aa4}
    .section{background:#fff;border:1px solid #e6e8eb;border-radius:16px;padding:16px;box-shadow:0 10px 28px rgba(31,50,81,.06);margin-bottom:16px}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
    .input,select,textarea{padding:10px;border:1px solid #d0d7de;border-radius:10px;background:#fff;color:#0d1117}
    label{font-size:.9rem;color:#57606a;margin-bottom:4px;display:block}
    .title{margin:0 0 8px}
    .btn-primary{background:#2f81f7;color:#fff;border:none;border-radius:10px;height:42px;padding:0 16px;font-weight:700}
    .btn{border:1px solid #d0d7de;border-radius:10px;height:42px;padding:0 14px;background:#fff}
    .errors{background:#fde8e7;border:1px solid #f4c7c5;color:#7a271a;border-radius:10px;padding:10px;margin-bottom:12px}
    .muted{color:#57606a}
  </style>
</head>
<body class="page theme-light">
<header class="topbar">
  <div class="brand-inline">
    <img src="assets/img/LPFS_logo.png" alt="LPF Clinique" style="height:28px">
    <span>Pré-admission</span>
  </div>
  <nav><a class="btn" href="dashboard.php">Quitter</a></nav>
</header>

<main class="container">
  <div class="progress">
    <div class="pill <?= $step===1?'active':'' ?>"><span class="n">1</span> HOSPITALISATION</div>
    <div class="pill <?= $step===2?'active':'' ?>"><span class="n">2</span> PATIENT</div>
    <div class="pill <?= $step===3?'active':'' ?>"><span class="n">3</span> COUVERTURE SOCIALE</div>
    <div class="pill <?= $step===4?'active':'' ?>"><span class="n">4</span> DOCUMENTS</div>
  </div>

  <?php if ($errors): ?>
    <div class="errors">
      <strong>Veuillez corriger :</strong>
      <ul style="margin:6px 0 0 16px;">
        <?php foreach($errors as $e): ?><li><?=h($e)?></li><?php endforeach; ?>
      </ul>
    </div>
  <?php endif; ?>

  <form method="post" enctype="multipart/form-data" action="preadm.php?step=<?=$step?>">
  <?php if ($step===1): ?>
    <section class="section">
      <h2 class="title">Hospitalisation</h2>
      <div class="grid3">
        <div><label>Date d’hospitalisation *</label><input class="input" type="date" name="date_hospitalisation" value="<?=v('s1','date_hospitalisation')?>" required></div>
        <div><label>Heure de l’intervention</label><input class="input" type="time" name="heure_intervention" value="<?=v('s1','heure_intervention')?>"></div>
        <div>
          <label>Médecin *</label>
          <select name="id_medecin" required>
            <option value="">Choix</option>
            <?php foreach($medecins as $m): ?>
              <option value="<?=$m['id_medecin']?>" <?= v('s1','id_medecin')==$m['id_medecin']?'selected':'' ?>>Médecin #<?=$m['id_medecin']?></option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
      <div class="grid2" style="margin-top:10px">
        <div>
          <label>Type d’hospitalisation *</label>
          <select name="id_type_hosp" required>
            <option value="">Choix</option>
            <?php foreach($types as $t): ?>
              <option value="<?=$t['id_type_hosp']?>" <?= v('s1','id_type_hosp')==$t['id_type_hosp']?'selected':'' ?>><?=h($t['libelle'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div>
          <label>Chambre particulière ?</label>
          <select name="id_chambre">
            <option value="">Aucune préférence</option>
            <?php foreach($chambres as $c): ?>
              <option value="<?=$c['id_chambre']?>" <?= v('s1','id_chambre')==$c['id_chambre']?'selected':'' ?>>
                Chambre <?=$c['id_chambre']?> <?= $c['double_chambre']?'(double)':'(simple)'?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>
      </div>
    </section>

  <?php elseif ($step===2): ?>
    <section class="section">
      <h2 class="title">Informations patient</h2>
      <div class="grid3">
        <div><label>Civilité *</label>
          <select name="civilite" required>
            <option value="">Choix</option>
            <?php foreach($civilites as $c): ?>
              <option value="<?=$c['code_civilite']?>" <?= v('s2','civilite')==$c['code_civilite']?'selected':'' ?>><?=h($c['libelle'])?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div><label>Nom de naissance *</label><input class="input" name="nom_naissance" value="<?=v('s2','nom_naissance')?>" required></div>
        <div><label>Nom d’épouse</label><input class="input" name="nom_epouse" value="<?=v('s2','nom_epouse')?>"></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>Prénom *</label><input class="input" name="prenom" value="<?=v('s2','prenom')?>" required></div>
        <div><label>Date de naissance *</label><input class="input" type="date" name="date_naissance" value="<?=v('s2','date_naissance')?>" required></div>
        <div><label>Téléphone</label><input class="input" name="telephone" value="<?=v('s2','telephone')?>" placeholder="10 chiffres"></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>Adresse *</label><input class="input" name="adresse" value="<?=v('s2','adresse')?>" required></div>
        <div><label>CP *</label><input class="input" name="cp" value="<?=v('s2','cp')?>" required></div>
        <div><label>Ville *</label><input class="input" name="ville" value="<?=v('s2','ville')?>" required></div>
      </div>
      <div class="grid2" style="margin-top:10px">
        <div><label>Email</label><input class="input" type="email" name="email" value="<?=v('s2','email')?>"></div>
        <div></div>
      </div>

      <hr style="margin:16px 0;border:none;border-top:1px solid #e6e8eb">
      <h3>Personne à prévenir</h3>
      <div class="grid3">
        <div><label>Nom *</label><input class="input" name="nomcontact" value="<?=v('s2','nomcontact')?>" required></div>
        <div><label>Prénom *</label><input class="input" name="prenomcontact" value="<?=v('s2','prenomcontact')?>" required></div>
        <div><label>Téléphone *</label><input class="input" name="telephonecontact" value="<?=v('s2','telephonecontact')?>" required></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>N°</label><input class="input" name="numadresse_contact" value="<?=v('s2','numadresse_contact')?>"></div>
        <div><label>Rue</label><input class="input" name="rueadresse_contact" value="<?=v('s2','rueadresse_contact')?>"></div>
        <div><label>Ville</label><input class="input" name="villeadresse_contact" value="<?=v('s2','villeadresse_contact')?>"></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>CP</label><input class="input" name="cpadresse_contact" value="<?=v('s2','cpadresse_contact')?>"></div>
        <div></div><div></div>
      </div>

      <hr style="margin:16px 0;border:none;border-top:1px solid #e6e8eb">
      <h3>Personne de confiance</h3>
      <div class="grid3">
        <div><label>Nom *</label><input class="input" name="nomconf" value="<?=v('s2','nomconf')?>" required></div>
        <div><label>Prénom *</label><input class="input" name="prenomconf" value="<?=v('s2','prenomconf')?>" required></div>
        <div><label>Téléphone *</label><input class="input" name="telephoneconf" value="<?=v('s2','telephoneconf')?>" required></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>N°</label><input class="input" name="numadresse_persconf" value="<?=v('s2','numadresse_persconf')?>"></div>
        <div><label>Rue</label><input class="input" name="rueadresse_persconf" value="<?=v('s2','rueadresse_persconf')?>"></div>
        <div><label>Ville</label><input class="input" name="villeadresse_persconf" value="<?=v('s2','villeadresse_persconf')?>"></div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>CP</label><input class="input" name="cpadresse_persconf" value="<?=v('s2','cpadresse_persconf')?>"></div>
        <div></div><div></div>
      </div>
    </section>

  <?php elseif ($step===3): ?>
    <section class="section">
      <h2 class="title">Couverture sociale</h2>
      <div class="grid2">
        <div><label>Organisme de sécu *</label><input class="input" name="organisme_ss" value="<?=v('s3','organisme_ss')?>" required></div>
        <div><label>Numéro de sécurité sociale *</label>
          <input class="input" name="num_secu" value="<?=v('s3','num_secu')?>" placeholder="15 chiffres sans espaces" required pattern="\d{15}" title="15 chiffres">
        </div>
      </div>
      <div class="grid3" style="margin-top:10px">
        <div><label>Le patient est-il l’assuré ? *</label>
          <select name="patient_est_assure" required>
            <option value="">Choix</option>
            <option value="1" <?=v('s3','patient_est_assure')==='1'?'selected':''?>>Oui</option>
            <option value="0" <?=v('s3','patient_est_assure')==='0'?'selected':''?>>Non</option>
          </select>
        </div>
        <div><label>Le patient est-il en ALD ? *</label>
          <select name="patient_en_ald" required>
            <option value="">Choix</option>
            <option value="1" <?=v('s3','patient_en_ald')==='1'?'selected':''?>>Oui</option>
            <option value="0" <?=v('s3','patient_en_ald')==='0'?'selected':''?>>Non</option>
          </select>
        </div>
        <div><label>Mutuelle / assurance</label><input class="input" name="nom_mutuelle" value="<?=v('s3','nom_mutuelle')?>"></div>
      </div>
      <div class="grid2" style="margin-top:10px">
        <div><label>Numéro d’adhérent</label><input class="input" name="num_adherent" value="<?=v('s3','num_adherent')?>"></div>
        <div></div>
      </div>
    </section>

  <?php else: ?>
    <section class="section">
      <h2 class="title">Pièces à joindre</h2>
      <div class="grid2">
        <div><label>Carte d’identité (recto/verso)</label><input type="file" name="carte_identite" accept=".png,.jpg,.jpeg,.pdf"></div>
        <div><label>Carte vitale</label><input type="file" name="carte_vitale" accept=".png,.jpg,.jpeg,.pdf"></div>
        <div><label>Carte de mutuelle</label><input type="file" name="carte_mutuelle" accept=".png,.jpg,.jpeg,.pdf"></div>
        <div><label>Livret de famille</label><input type="file" name="livret_famille" accept=".png,.jpg,.jpeg,.pdf"></div>
        <div><label>Autorisation de soin (mineurs)</label><input type="file" name="autorisation_soin" accept=".png,.jpg,.jpeg,.pdf"></div>
        <div><label>Décision du juge (le cas échéant)</label><input type="file" name="decision_juge" accept=".png,.jpg,.jpeg,.pdf"></div>
      </div>
      <p class="muted" style="margin-top:8px">Formats acceptés : JPG, PNG, PDF.</p>
    </section>
  <?php endif; ?>

    <div style="display:flex;justify-content:space-between;gap:10px">
      <div>
        <?php if($step>1): ?>
          <button class="btn" type="submit" name="nav_prev" value="1">← Précédent</button>
        <?php endif; ?>
      </div>
      <div>
        <?php if($step<4): ?>
          <button class="btn btn-primary" type="submit">Suivant →</button>
        <?php else: ?>
          <button class="btn btn-primary" type="submit">Valider</button>
        <?php endif; ?>
      </div>
    </div>
  </form>
</main>
</body>
</html>
