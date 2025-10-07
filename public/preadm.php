<?php
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) session_start();
if (!isset($_SESSION['preadm'])) $_SESSION['preadm'] = [
  'step1'=>[], 'step2'=>[], 'step3'=>[], 'files'=>[]
];

function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function only_digits($s){ return preg_replace('/\D+/','', (string)$s); }
function tel_fr_ok($t){ return strlen(only_digits($t))===10; }
function nir_norm($nir){ return preg_replace('/\s+/', '', strtoupper($nir)); }
function nir_is_valid($nir_raw, $civilite, $dob, &$err=null){
  $nir = nir_norm($nir_raw);
  if(!preg_match('/^\d{15}$/',$nir)){ $err="format (15 chiffres)"; return false; }
  $n13 = substr($nir,0,13); $key=(int)substr($nir,13,2);
  $mod=0; for($i=0;$i<13;$i++){ $mod = ($mod*10 + (int)$n13[$i]) % 97; }
  $calc = 97 - $mod; if($calc===97) $calc=0; if($calc!==$key){ $err="clé 97"; return false; }
  $sex=(int)$n13[0];
  if($civilite==='M' && $sex!==1){ $err="civilité (M)"; return false; }
  if(($civilite==='MME'||$civilite==='MLE') && $sex!==2){ $err="civilité (F)"; return false; }
  $yy=substr($n13,1,2); $mm=substr($n13,3,2);
  $d=DateTime::createFromFormat('Y-m-d',$dob);
  if(!$d){ $err="date naissance"; return false; }
  if($yy!==$d->format('y') || $mm!==$d->format('m')){ $err="année/mois naissance"; return false; }
  return true;
}

$step = max(1, min(4, (int)($_GET['step'] ?? 1)));
$errors=[];

/* --- listes pour selects --- */
$types=[]; $chambres=[]; $civilites=[]; $medecins=[];
$r=$conn->query("SELECT id_type_hosp, libelle FROM TypeHospitalisation ORDER BY libelle");
while($x=$r->fetch_assoc()) $types[]=$x; $r->close();
$r=$conn->query("SELECT id_chambre, double_chambre FROM Chambre ORDER BY id_chambre");
while($x=$r->fetch_assoc()) $chambres[]=$x; $r->close();
$r=$conn->query("SELECT code_civilite, libelle FROM Civilite ORDER BY libelle");
while($x=$r->fetch_assoc()) $civilites[]=$x; $r->close();
$r=$conn->query("SELECT id_medecin FROM EntiteMedecin ORDER BY id_medecin");
while($x=$r->fetch_assoc()) $medecins[]=$x; $r->close();

/* --------- POST HANDLER (par étape) --------- */
if ($_SERVER['REQUEST_METHOD']==='POST') {
  if (isset($_POST['nav_prev'])) {            // bouton précédent
    $step = max(1, $step-1);
    header("Location: preadm.php?step=".$step); exit;
  }

  if ($step===1) {
    $data = [
      'date_hospitalisation'=>trim($_POST['date_hospitalisation'] ?? ''),
      'heure_intervention'  =>trim($_POST['heure_intervention'] ?? ''),
      'id_medecin'          =>(int)($_POST['id_medecin'] ?? 0),
      'id_type_hosp'        =>(int)($_POST['id_type_hosp'] ?? 0),
      'id_chambre'          =>strlen($_POST['id_chambre'] ?? '')?(int)$_POST['id_chambre']:null,
    ];
    if(!$data['date_hospitalisation'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['date_hospitalisation']))
      $errors[]="Date d'hospitalisation invalide";
    if($data['heure_intervention'] && !preg_match('/^\d{2}:\d{2}$/',$data['heure_intervention']))
      $errors[]="Heure d'intervention invalide";
    if($data['id_medecin']<=0)   $errors[]="Choisir un médecin";
    if($data['id_type_hosp']<=0) $errors[]="Choisir un type d'hospitalisation";
    if(!$errors){ $_SESSION['preadm']['step1']=$data; header("Location: preadm.php?step=2"); exit; }
  }

  if ($step===2) {
    $data = [
      'civilite'  =>trim($_POST['civilite'] ?? ''),
      'nom_naissance'=>trim($_POST['nom_naissance'] ?? ''),
      'nom_epouse'=>trim($_POST['nom_epouse'] ?? ''),
      'prenom'    =>trim($_POST['prenom'] ?? ''),
      'date_naissance'=>trim($_POST['date_naissance'] ?? ''),
      'adresse'   =>trim($_POST['adresse'] ?? ''),
      'cp'        =>trim($_POST['cp'] ?? ''),
      'ville'     =>trim($_POST['ville'] ?? ''),
      'email'     =>trim($_POST['email'] ?? ''),
      'telephone' =>trim($_POST['telephone'] ?? ''),
      // contact à prévenir
      'nomcontact'=>trim($_POST['nomcontact'] ?? ''),
      'prenomcontact'=>trim($_POST['prenomcontact'] ?? ''),
      'telephonecontact'=>trim($_POST['telephonecontact'] ?? ''),
      'numadresse_contact'=>trim($_POST['numadresse_contact'] ?? ''),
      'rueadresse_contact'=>trim($_POST['rueadresse_contact'] ?? ''),
      'villeadresse_contact'=>trim($_POST['villeadresse_contact'] ?? ''),
      'cpadresse_contact'=>trim($_POST['cpadresse_contact'] ?? ''),
      // personne de confiance
      'nomconf'=>trim($_POST['nomconf'] ?? ''),
      'prenomconf'=>trim($_POST['prenomconf'] ?? ''),
      'telephoneconf'=>trim($_POST['telephoneconf'] ?? ''),
      'numadresse_persconf'=>trim($_POST['numadresse_persconf'] ?? ''),
      'rueadresse_persconf'=>trim($_POST['rueadresse_persconf'] ?? ''),
      'villeadresse_persconf'=>trim($_POST['villeadresse_persconf'] ?? ''),
      'cpadresse_persconf'=>trim($_POST['cpadresse_persconf'] ?? ''),
    ];
    if(!$data['civilite']) $errors[]="Civilité requise";
    if(!$data['nom_naissance'] || !$data['prenom']) $errors[]="Nom/prénom requis";
    if(!$data['date_naissance'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$data['date_naissance'])) $errors[]="Date naissance invalide";
    if(!$data['adresse'] || !$data['cp'] || !$data['ville']) $errors[]="Adresse complète requise";
    if($data['email'] && !filter_var($data['email'], FILTER_VALIDATE_EMAIL)) $errors[]="Email invalide";
    if($data['telephone'] && !tel_fr_ok($data['telephone'])) $errors[]="Téléphone patient: 10 chiffres";

    if(!$data['nomcontact']||!$data['prenomcontact']||!tel_fr_ok($data['telephonecontact']))
      $errors[]="Personne à prévenir: nom/prénom/téléphone";
    if(!$data['nomconf']||!$data['prenomconf']||!tel_fr_ok($data['telephoneconf']))
      $errors[]="Personne de confiance: nom/prénom/téléphone";

    if(!$errors){ $_SESSION['preadm']['step2']=$data; header("Location: preadm.php?step=3"); exit; }
  }

  if ($step===3) {
    $data = [
      'organisme_ss'=>trim($_POST['organisme_ss'] ?? ''),
      'num_secu'    =>trim($_POST['num_secu'] ?? ''),
      'patient_est_assure'=>(int)($_POST['patient_est_assure'] ?? -1),
      'patient_en_ald'    =>(int)($_POST['patient_en_ald'] ?? -1),
      'nom_mutuelle'=>trim($_POST['nom_mutuelle'] ?? ''),
      'num_adherent'=>trim($_POST['num_adherent'] ?? ''),
    ];
    if(!$data['organisme_ss']) $errors[]="Organisme de sécu requis";
    if($data['patient_est_assure']<0 || $data['patient_en_ald']<0) $errors[]="Champs assurée/ALD requis";

    // NIR vs civilité+naissance (déjà stockées en step2)
    $s2 = $_SESSION['preadm']['step2'];
    $nir_err=null;
    if(!nir_is_valid($data['num_secu'], $s2['civilite'] ?? '', $s2['date_naissance'] ?? '', $nir_err))
      $errors[]="Numéro de sécu invalide: $nir_err";

    if(!$errors){ $_SESSION['preadm']['step3']=$data; header("Location: preadm.php?step=4"); exit; }
  }

  if ($step===4) {
    // on garde juste les fichiers en mémoire temporaire (chemin)
    $names=['carte_identite','carte_vitale','carte_mutuelle','livret_famille','autorisation_soin','decision_juge'];
    foreach($names as $n){
      if(isset($_FILES[$n]) && is_uploaded_file($_FILES[$n]['tmp_name'])){
        $_SESSION['preadm']['files'][$n] = file_get_contents($_FILES[$n]['tmp_name']);
      }
    }

    // --- INSERTS FINAUX ---
    $s1=$_SESSION['preadm']['step1']; $s2=$_SESSION['preadm']['step2']; $s3=$_SESSION['preadm']['step3']; $files=$_SESSION['preadm']['files'];
    try{
      $conn->begin_transaction();

      // Patient
      $mineur = (new DateTime($s2['date_naissance']))->diff(new DateTime('today'))->y < 18 ? 1 : 0;
      $sql="INSERT INTO Patient (civilite, nom_naissance, nom_epouse, prenom, date_naissance, adresse, cp, ville, email, telephone, mineur)
            VALUES (?,?,?,?,?,?,?,?,?,?,?)";
      $st=$conn->prepare($sql);
      $st->bind_param("ssssssssssi",
        $s2['civilite'],$s2['nom_naissance'],$s2['nom_epouse'],$s2['prenom'],$s2['date_naissance'],
        $s2['adresse'],$s2['cp'],$s2['ville'],$s2['email'],$s2['telephone'],$mineur
      );
      if(!$st->execute()) throw new Exception("Insert patient"); $id_patient=$st->insert_id; $st->close();

      // Contact
      $sql="INSERT INTO Contact (
        id_patient,
        nomconf, prenomconf, telephoneconf,
        numadresse_persconf, rueadresse_persconf, villeadresse_persconf, cpadresse_persconf,
        nomcontact, prenomcontact, telephonecontact,
        numadresse_contact, rueadresse_contact, villeadresse_contact, cpadresse_contact
      ) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)";
      $st=$conn->prepare($sql);
      $st->bind_param("isssisssisssiss",
        $id_patient,
        $s2['nomconf'],$s2['prenomconf'],$s2['telephoneconf'],
        $s2['numadresse_persconf'],$s2['rueadresse_persconf'],$s2['villeadresse_persconf'],$s2['cpadresse_persconf'],
        $s2['nomcontact'],$s2['prenomcontact'],$s2['telephonecontact'],
        $s2['numadresse_contact'],$s2['rueadresse_contact'],$s2['villeadresse_contact'],$s2['cpadresse_contact']
      );
      if(!$st->execute()) throw new Exception("Insert contact"); $id_contact=$st->insert_id; $st->close();

      // Couverture
      $sql="INSERT INTO CouvertureSociale
        (id_patient, organisme_ss, num_secu, patient_est_assure, patient_en_ald, nom_mutuelle, num_adherent)
        VALUES (?,?,?,?,?,?,?)
        ON DUPLICATE KEY UPDATE organisme_ss=VALUES(organisme_ss), num_secu=VALUES(num_secu),
        patient_est_assure=VALUES(patient_est_assure), patient_en_ald=VALUES(patient_en_ald),
        nom_mutuelle=VALUES(nom_mutuelle), num_adherent=VALUES(num_adherent)";
      $st=$conn->prepare($sql);
      $st->bind_param("issiiis",$id_patient,$s3['organisme_ss'],$s3['num_secu'],$s3['patient_est_assure'],$s3['patient_en_ald'],$s3['nom_mutuelle'],$s3['num_adherent']);
      if(!$st->execute()) throw new Exception("Insert couverture"); $st->close();

      // Pré-admission
      $sql="INSERT INTO PreAdmission
        (id_patient, id_medecin, id_type_hosp, id_chambre, id_contact, date_hospitalisation, heure_intervention, statut)
        VALUES (?,?,?,?,?,?,?, 'EN_COURS')";
      $st=$conn->prepare($sql);
      $st->bind_param("iiiisss",$id_patient,$s1['id_medecin'],$s1['id_type_hosp'],$s1['id_chambre'],$id_contact,$s1['date_hospitalisation'],$s1['heure_intervention']);
      if(!$st->execute()) throw new Exception("Insert preadmission"); $id_preadm=$st->insert_id; $st->close();

      // Documents (si pièces)
      if(array_filter($files)){
        $sql="INSERT INTO Documents (id_preadm, carte_identite, carte_vitale, carte_mutuelle, livret_famille, autorisation_soin, decision_juge)
              VALUES (?,?,?,?,?,?,?)";
        $st=$conn->prepare($sql);
        $a=$files['carte_identite']??null; $b=$files['carte_vitale']??null; $c=$files['carte_mutuelle']??null;
        $d=$files['livret_famille']??null; $e=$files['autorisation_soin']??null; $f=$files['decision_juge']??null;
        $st->bind_param("issssss",$id_preadm,$a,$b,$c,$d,$e,$f);
        if(!$st->execute()) throw new Exception("Insert documents"); $st->close();
      }

      $conn->commit();
      // reset wizard
      unset($_SESSION['preadm']);
      header("Location: dashboard.php");
      exit;
    } catch(Throwable $e){
      $conn->rollback();
      $errors[]="Erreur enregistrement: ".$e->getMessage();
    }
  }
}

/* ----- helpers values (pré-remplissage depuis session) ----- */
function v($step, $name, $default=''){ return h($_SESSION['preadm'][$step][$name] ?? $default); }

/* ---------------------- VIEW ---------------------- */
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
            <div><label>Date d’hospitalisation *</label><input class="input" type="date" name="date_hospitalisation" value="<?=v('step1','date_hospitalisation')?>" required></div>
            <div><label>Heure de l’intervention</label><input class="input" type="time" name="heure_intervention" value="<?=v('step1','heure_intervention')?>"></div>
            <div>
              <label>Nom du médecin *</label>
              <select name="id_medecin" required>
                <option value="">Choix</option>
                <?php foreach($medecins as $m): ?>
                  <option value="<?=$m['id_medecin']?>" <?= v('step1','id_medecin')==$m['id_medecin']?'selected':'' ?>>
                    Médecin #<?=$m['id_medecin']?>
                  </option>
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
                  <option value="<?=$t['id_type_hosp']?>" <?= v('step1','id_type_hosp')==$t['id_type_hosp']?'selected':'' ?>>
                    <?=h($t['libelle'])?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div>
              <label>Chambre particulière ?</label>
              <select name="id_chambre">
                <option value="">Aucune préférence</option>
                <?php foreach($chambres as $c): ?>
                  <option value="<?=$c['id_chambre']?>" <?= v('step1','id_chambre')==$c['id_chambre']?'selected':'' ?>>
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
                  <option value="<?=$c['code_civilite']?>" <?= v('step2','civilite')==$c['code_civilite']?'selected':'' ?>><?=h($c['libelle'])?></option>
                <?php endforeach; ?>
              </select>
            </div>
            <div><label>Nom de naissance *</label><input class="input" name="nom_naissance" value="<?=v('step2','nom_naissance')?>" required></div>
            <div><label>Nom d’épouse</label><input class="input" name="nom_epouse" value="<?=v('step2','nom_epouse')?>"></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>Prénom *</label><input class="input" name="prenom" value="<?=v('step2','prenom')?>" required></div>
            <div><label>Date de naissance *</label><input class="input" type="date" name="date_naissance" value="<?=v('step2','date_naissance')?>" required></div>
            <div><label>Téléphone</label><input class="input" name="telephone" value="<?=v('step2','telephone')?>" placeholder="10 chiffres"></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>Adresse *</label><input class="input" name="adresse" value="<?=v('step2','adresse')?>" required></div>
            <div><label>CP *</label><input class="input" name="cp" value="<?=v('step2','cp')?>" required></div>
            <div><label>Ville *</label><input class="input" name="ville" value="<?=v('step2','ville')?>" required></div>
          </div>
          <div class="grid2" style="margin-top:10px">
            <div><label>Email</label><input class="input" type="email" name="email" value="<?=v('step2','email')?>"></div>
            <div></div>
          </div>

          <hr style="margin:16px 0;border:none;border-top:1px solid #e6e8eb">
          <h3>Coordonnées personne à prévenir</h3>
          <div class="grid3">
            <div><label>Nom *</label><input class="input" name="nomcontact" value="<?=v('step2','nomcontact')?>" required></div>
            <div><label>Prénom *</label><input class="input" name="prenomcontact" value="<?=v('step2','prenomcontact')?>" required></div>
            <div><label>Téléphone *</label><input class="input" name="telephonecontact" value="<?=v('step2','telephonecontact')?>" required></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>N°</label><input class="input" name="numadresse_contact" value="<?=v('step2','numadresse_contact')?>"></div>
            <div><label>Rue</label><input class="input" name="rueadresse_contact" value="<?=v('step2','rueadresse_contact')?>"></div>
            <div><label>Ville</label><input class="input" name="villeadresse_contact" value="<?=v('step2','villeadresse_contact')?>"></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>CP</label><input class="input" name="cpadresse_contact" value="<?=v('step2','cpadresse_contact')?>"></div>
            <div></div><div></div>
          </div>

          <hr style="margin:16px 0;border:none;border-top:1px solid #e6e8eb">
          <h3>Coordonnées personne de confiance</h3>
          <div class="grid3">
            <div><label>Nom *</label><input class="input" name="nomconf" value="<?=v('step2','nomconf')?>" required></div>
            <div><label>Prénom *</label><input class="input" name="prenomconf" value="<?=v('step2','prenomconf')?>" required></div>
            <div><label>Téléphone *</label><input class="input" name="telephoneconf" value="<?=v('step2','telephoneconf')?>" required></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>N°</label><input class="input" name="numadresse_persconf" value="<?=v('step2','numadresse_persconf')?>"></div>
            <div><label>Rue</label><input class="input" name="rueadresse_persconf" value="<?=v('step2','rueadresse_persconf')?>"></div>
            <div><label>Ville</label><input class="input" name="villeadresse_persconf" value="<?=v('step2','villeadresse_persconf')?>"></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>CP</label><input class="input" name="cpadresse_persconf" value="<?=v('step2','cpadresse_persconf')?>"></div>
            <div></div><div></div>
          </div>
        </section>
      <?php elseif ($step===3): ?>
        <section class="section">
          <h2 class="title">Couverture sociale</h2>
          <div class="grid2">
            <div><label>Organisme de sécu *</label><input class="input" name="organisme_ss" value="<?=v('step3','organisme_ss')?>" required></div>
            <div><label>Numéro de sécurité sociale *</label><input class="input" name="num_secu" value="<?=v('step3','num_secu')?>" placeholder="15 chiffres" required></div>
          </div>
          <div class="grid3" style="margin-top:10px">
            <div><label>Le patient est-il l’assuré ? *</label>
              <select name="patient_est_assure" required>
                <option value="">Choix</option>
                <option value="1" <?=v('step3','patient_est_assure')==='1'?'selected':''?>>Oui</option>
                <option value="0" <?=v('step3','patient_est_assure')==='0'?'selected':''?>>Non</option>
              </select>
            </div>
            <div><label>Le patient est-il en ALD ? *</label>
              <select name="patient_en_ald" required>
                <option value="">Choix</option>
                <option value="1" <?=v('step3','patient_en_ald')==='1'?'selected':''?>>Oui</option>
                <option value="0" <?=v('step3','patient_en_ald')==='0'?'selected':''?>>Non</option>
              </select>
            </div>
            <div><label>Mutuelle / assurance</label><input class="input" name="nom_mutuelle" value="<?=v('step3','nom_mutuelle')?>"></div>
          </div>
          <div class="grid2" style="margin-top:10px">
            <div><label>Numéro d’adhérent</label><input class="input" name="num_adherent" value="<?=v('step3','num_adherent')?>"></div>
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
          <p class="muted" style="margin-top:8px">Formats: JPG, PNG, PDF.</p>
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
