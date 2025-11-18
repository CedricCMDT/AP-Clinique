<?php
/*==========================================
  PRE-ADMISSION (wizard 4 étapes)
  Hypothèses schéma (après patch) :
   - Patient(num_secu PK)
   - CouvertureSociale(num_secu PK)
   - Documents(num_secu PK)
   - PersAPrevenir(num_secu PK?) / PersConfiance(num_secu PK?)
   - PreAdmission(id_preadm AI PK, num_secu FK, …)
==========================================*/
require_once '../includes/db.php';
require_once '../includes/auth.php';
require_login();

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

/* ---------- Helpers ---------- */
function h($v){ return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function digits($s){ return preg_replace('/\D+/', '', (string)$s); }
function tel_ok($t){ return (bool)preg_match('/^[0-9]{10}$/', digits($t)); }
function nir_norm($nir){ return preg_replace('/\s+/', '', (string)$nir); }

/* NIR : 15 chiffres + clé 97 + cohérences basiques */
function nir_is_valid($nir_raw, $civilite, $dob, &$err=null){
  $nir = nir_norm($nir_raw);
  if (!preg_match('/^\d{15}$/', $nir)) { $err='format (15 chiffres)'; return false; }

  $n13 = substr($nir,0,13); $cle=(int)substr($nir,13,2);
  $mod=0;
  for($i=0;$i<13;$i++){
    $mod = ($mod*10 + (int)$n13[$i]) % 97;
  }
  $calc = 97 - $mod;
  if ($calc===97) $calc=0;
  if ($calc!==$cle){ $err='clé 97'; return false; }

  $c = strtoupper(trim((string)$civilite));
  $sex_expected = ($c==='M')?1:(($c==='MME'||$c==='MLE'||$c==='F')?2:0);
  if ($sex_expected && (int)$n13[0]!==$sex_expected){ $err='civilité'; return false; }

  $d = DateTime::createFromFormat('Y-m-d', (string)$dob);
  if(!$d){ $err='date naissance'; return false; }
  if (substr($n13,1,2)!==$d->format('y') || substr($n13,3,2)!==$d->format('m')){
    $err='année/mois naissance'; return false;
  }
  return true;
}

function v($step,$key,$def=''){
  return h($_SESSION['preadm'][$step][$key] ?? $def);
}

/* ---------- State ---------- */
$_SESSION['preadm'] = $_SESSION['preadm'] ?? ['s1'=>[], 's2'=>[], 's3'=>[]];

// mode édition ?
$id_preadm = isset($_GET['id_preadm'])
  ? (int)$_GET['id_preadm']
  : (int)($_SESSION['preadm_id'] ?? 0);

$isEdit = $id_preadm > 0;
if ($isEdit) {
    $_SESSION['preadm_id'] = $id_preadm;
}

$step   = max(1, min(4, (int)($_GET['step'] ?? 1)));
$errors = [];

/* ---------- Pré-chargement en mode édition ---------- */
if ($isEdit && empty($_SESSION['preadm_loaded'])) {

    // 1) PreAdmission
    $sql = "SELECT id_preadm,num_secu,id_medecin,id_type_hosp,id_chambre,
                   date_hospitalisation,heure_intervention,
                   id_personne_conf,id_personne_prev
            FROM PreAdmission
            WHERE id_preadm = ?
            LIMIT 1";
    $st = $conn->prepare($sql);
    $st->bind_param("i", $id_preadm);
    $st->execute();
    $res = $st->get_result();
    $pa  = $res->fetch_assoc();
    $st->close();

    if ($pa) {
        // s1 : hospitalisation
        $_SESSION['preadm']['s1'] = [
            'date_hospitalisation' => $pa['date_hospitalisation'] ?? '',
            'heure_intervention'   => substr((string)($pa['heure_intervention'] ?? ''),0,5),
            'id_medecin'           => (int)($pa['id_medecin'] ?? 0),
            'id_type_hosp'         => (int)($pa['id_type_hosp'] ?? 0),
            'id_chambre'           => $pa['id_chambre'] !== null ? (int)$pa['id_chambre'] : null,
        ];

        $num_secu = $pa['num_secu'];

        // 2) Patient
        $sql = "SELECT num_secu,civilite,nom_naissance,nom_epouse,prenom,
                       date_naissance,adresse,cp,ville,email,telephone
                FROM Patient
                WHERE num_secu = ?
                LIMIT 1";
        $st = $conn->prepare($sql);
        $st->bind_param("s", $num_secu);
        $st->execute();
        $res = $st->get_result();
        $p   = $res->fetch_assoc();
        $st->close();

        // 3) Pers à prévenir / confiance
        $prev = $conf = [
            'nom'   => '', 'prenom' => '', 'tel' => '',
            'num'   => '', 'rue'    => '', 'ville' => '', 'cp' => '',
        ];

        if (!empty($pa['id_personne_prev'])) {
            $sql = "SELECT nom,prenom,telephone,numadresse,rue,ville,cp
                    FROM Personne WHERE id_personne = ? LIMIT 1";
            $st = $conn->prepare($sql);
            $st->bind_param("i", $pa['id_personne_prev']);
            $st->execute();
            $res = $st->get_result();
            if ($row = $res->fetch_assoc()) {
                $prev = [
                    'nom'   => $row['nom'] ?? '',
                    'prenom'=> $row['prenom'] ?? '',
                    'tel'   => $row['telephone'] ?? '',
                    'num'   => $row['numadresse'] ?? '',
                    'rue'   => $row['rue'] ?? '',
                    'ville' => $row['ville'] ?? '',
                    'cp'    => $row['cp'] ?? '',
                ];
            }
            $st->close();
        }

        if (!empty($pa['id_personne_conf'])) {
            $sql = "SELECT nom,prenom,telephone,numadresse,rue,ville,cp
                    FROM Personne WHERE id_personne = ? LIMIT 1";
            $st = $conn->prepare($sql);
            $st->bind_param("i", $pa['id_personne_conf']);
            $st->execute();
            $res = $st->get_result();
            if ($row = $res->fetch_assoc()) {
                $conf = [
                    'nom'   => $row['nom'] ?? '',
                    'prenom'=> $row['prenom'] ?? '',
                    'tel'   => $row['telephone'] ?? '',
                    'num'   => $row['numadresse'] ?? '',
                    'rue'   => $row['rue'] ?? '',
                    'ville' => $row['ville'] ?? '',
                    'cp'    => $row['cp'] ?? '',
                ];
            }
            $st->close();
        }

        // 4) Couverture sociale
        $cov = [
            'organisme_ss'      => '',
            'num_secu'          => $num_secu,
            'patient_est_assure'=> '',
            'patient_en_ald'    => '',
            'nom_mutuelle'      => '',
            'num_adherent'      => '',
        ];

        $sql = "SELECT organisme_ss,patient_est_assure,patient_en_ald,nom_mutuelle,num_adherent
                FROM CouvertureSociale WHERE num_secu = ? LIMIT 1";
        $st = $conn->prepare($sql);
        $st->bind_param("s", $num_secu);
        $st->execute();
        $res = $st->get_result();
        if ($row = $res->fetch_assoc()) {
            $cov['organisme_ss']       = $row['organisme_ss'] ?? '';
            $cov['patient_est_assure'] = (string)($row['patient_est_assure'] ?? '');
            $cov['patient_en_ald']     = (string)($row['patient_en_ald'] ?? '');
            $cov['nom_mutuelle']       = $row['nom_mutuelle'] ?? '';
            $cov['num_adherent']       = $row['num_adherent'] ?? '';
        }
        $st->close();

        // Détection auto "même personne" (basée sur les principaux champs)
        $same_contact_conf = (
          $prev['nom']   === $conf['nom']   &&
          $prev['prenom']=== $conf['prenom']&&
          digits($prev['tel']) === digits($conf['tel']) &&
          $prev['num']   === $conf['num']   &&
          $prev['rue']   === $conf['rue']   &&
          $prev['ville'] === $conf['ville'] &&
          $prev['cp']    === $conf['cp']
        ) ? 1 : 0;

        // s2 : patient & contacts
        $_SESSION['preadm']['s2'] = [
            'civilite'          => $p['civilite'] ?? '',
            'nom_naissance'     => $p['nom_naissance'] ?? '',
            'nom_epouse'        => $p['nom_epouse'] ?? '',
            'prenom'            => $p['prenom'] ?? '',
            'date_naissance'    => $p['date_naissance'] ?? '',
            'adresse'           => $p['adresse'] ?? '',
            'cp'                => $p['cp'] ?? '',
            'ville'             => $p['ville'] ?? '',
            'email'             => $p['email'] ?? '',
            'telephone'         => $p['telephone'] ?? '',
            // personne à prévenir
            'prev_nom'          => $prev['nom'],
            'prev_prenom'       => $prev['prenom'],
            'prev_tel'          => $prev['tel'],
            'prev_num'          => $prev['num'],
            'prev_rue'          => $prev['rue'],
            'prev_ville'        => $prev['ville'],
            'prev_cp'           => $prev['cp'],
            // personne de confiance
            'conf_nom'          => $conf['nom'],
            'conf_prenom'       => $conf['prenom'],
            'conf_tel'          => $conf['tel'],
            'conf_num'          => $conf['num'],
            'conf_rue'          => $conf['rue'],
            'conf_ville'        => $conf['ville'],
            'conf_cp'           => $conf['cp'],
            // mapping pour les noms du formulaire
            'nomcontact'             => $prev['nom'],
            'prenomcontact'          => $prev['prenom'],
            'telephonecontact'       => $prev['tel'],
            'numadresse_contact'     => $prev['num'],
            'rueadresse_contact'     => $prev['rue'],
            'villeadresse_contact'   => $prev['ville'],
            'cpadresse_contact'      => $prev['cp'],
            'nomconf'                => $conf['nom'],
            'prenomconf'             => $conf['prenom'],
            'telephoneconf'          => $conf['tel'],
            'numadresse_persconf'    => $conf['num'],
            'rueadresse_persconf'    => $conf['rue'],
            'villeadresse_persconf'  => $conf['ville'],
            'cpadresse_persconf'     => $conf['cp'],
            // flag même personne
            'same_contact_conf'      => $same_contact_conf,
        ];

        // s3 : couverture
        $_SESSION['preadm']['s3'] = [
            'organisme_ss'      => $cov['organisme_ss'],
            'num_secu'          => $cov['num_secu'],
            'patient_est_assure'=> $cov['patient_est_assure'],
            'patient_en_ald'    => $cov['patient_en_ald'],
            'nom_mutuelle'      => $cov['nom_mutuelle'],
            'num_adherent'      => $cov['num_adherent'],
        ];

        $_SESSION['preadm_loaded'] = true;
    } else {
        // id inexistant → on repasse en mode création
        $isEdit = false;
        unset($_SESSION['preadm_id'], $_SESSION['preadm_loaded']);
    }
}

/* ---------- Listes ---------- */
$types=$chambres=$civilites=$medecins=[];
if ($res=$conn->query("SELECT id_type_hosp,libelle FROM TypeHospitalisation ORDER BY libelle")) {
    while($x=$res->fetch_assoc()) $types[]=$x;
    $res->close();
}
if ($res=$conn->query("SELECT id_chambre,double_chambre FROM Chambre ORDER BY id_chambre")) {
    while($x=$res->fetch_assoc()) $chambres[]=$x;
    $res->close();
}
if ($res=$conn->query("SELECT code_civilite,libelle FROM Civilite ORDER BY libelle")) {
    while($x=$res->fetch_assoc()) $civilites[]=$x;
    $res->close();
}
if ($res=$conn->query("SELECT id_medecin FROM EntiteMedecin ORDER BY id_medecin")) {
    while($x=$res->fetch_assoc()) $medecins[]=$x;
    $res->close();
}

/* ---------- POST ---------- */
if ($_SERVER['REQUEST_METHOD']==='POST') {

  if (isset($_POST['nav_prev'])) {
    header('Location: preadm.php?step='.max(1,$step-1).($isEdit ? '&id_preadm='.$id_preadm : '')); exit;
  }

  /* Étape 1 */
  if ($step===1) {
    $d = [
      'date_hospitalisation'=>trim($_POST['date_hospitalisation'] ?? ''),
      'heure_intervention'  =>trim($_POST['heure_intervention'] ?? ''),
      'id_medecin'          =>(int)($_POST['id_medecin'] ?? 0),
      'id_type_hosp'        =>(int)($_POST['id_type_hosp'] ?? 0),
      'id_chambre'          =>strlen($_POST['id_chambre'] ?? '') ? (int)$_POST['id_chambre'] : null,
    ];
    if (!$d['date_hospitalisation'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$d['date_hospitalisation']))
        $errors[]="Date d'hospitalisation invalide";
    if ($d['heure_intervention'] && !preg_match('/^\d{2}:\d{2}$/',$d['heure_intervention']))
        $errors[]="Heure d'intervention invalide";
    if ($d['id_medecin']<=0)   $errors[]="Choisir un médecin";
    if ($d['id_type_hosp']<=0) $errors[]="Choisir un type d'hospitalisation";

    if (!$errors){
      $_SESSION['preadm']['s1']=$d;
      header('Location: preadm.php?step=2'.($isEdit ? '&id_preadm='.$id_preadm : '')); exit;
    }
  }

  /* Étape 2 */
  if ($step===2) {
    $F = fn($k)=>trim($_POST[$k] ?? '');
    $d = [
      'civilite'=>$F('civilite'),'nom_naissance'=>$F('nom_naissance'),'nom_epouse'=>$F('nom_epouse'),
      'prenom'=>$F('prenom'),'date_naissance'=>$F('date_naissance'),
      'adresse'=>$F('adresse'),'cp'=>$F('cp'),'ville'=>$F('ville'),
      'email'=>$F('email'),'telephone'=>$F('telephone'),
      'prev_nom'=>$F('nomcontact'),'prev_prenom'=>$F('prenomcontact'),'prev_tel'=>$F('telephonecontact'),
      'prev_num'=>$F('numadresse_contact'),'prev_rue'=>$F('rueadresse_contact'),'prev_ville'=>$F('villeadresse_contact'),'prev_cp'=>$F('cpadresse_contact'),
      'conf_nom'=>$F('nomconf'),'conf_prenom'=>$F('prenomconf'),'conf_tel'=>$F('telephoneconf'),
      'conf_num'=>$F('numadresse_persconf'),'conf_rue'=>$F('rueadresse_persconf'),'conf_ville'=>$F('villeadresse_persconf'),'conf_cp'=>$F('cpadresse_persconf'),
      // mapping formulaire
      'nomcontact'=>$F('nomcontact'),'prenomcontact'=>$F('prenomcontact'),'telephonecontact'=>$F('telephonecontact'),
      'numadresse_contact'=>$F('numadresse_contact'),'rueadresse_contact'=>$F('rueadresse_contact'),
      'villeadresse_contact'=>$F('villeadresse_contact'),'cpadresse_contact'=>$F('cpadresse_contact'),
      'nomconf'=>$F('nomconf'),'prenomconf'=>$F('prenomconf'),'telephoneconf'=>$F('telephoneconf'),
      'numadresse_persconf'=>$F('numadresse_persconf'),'rueadresse_persconf'=>$F('rueadresse_persconf'),
      'villeadresse_persconf'=>$F('villeadresse_persconf'),'cpadresse_persconf'=>$F('cpadresse_persconf'),
    ];
    // case "même personne"
    $d['same_contact_conf'] = isset($_POST['same_contact_conf']) ? 1 : 0;
    $same = $d['same_contact_conf'] == 1;

    if (!$d['civilite']) $errors[]="Civilité requise";
    if (!$d['nom_naissance'] || !$d['prenom']) $errors[]="Nom/prénom requis";
    if (!$d['date_naissance'] || !preg_match('/^\d{4}-\d{2}-\d{2}$/',$d['date_naissance'])) $errors[]="Date naissance invalide";
    if (!$d['adresse'] || !$d['cp'] || !$d['ville']) $errors[]="Adresse complète requise";
    if ($d['email'] && !filter_var($d['email'], FILTER_VALIDATE_EMAIL)) $errors[]="Email invalide";
    if ($d['telephone'] && !tel_ok($d['telephone'])) $errors[]="Téléphone patient invalide (10 chiffres)";

    // Personne à prévenir : toujours obligatoire
    if (!$d['prev_nom']||!$d['prev_prenom']||!tel_ok($d['prev_tel'])) {
        $errors[]="Personne à prévenir : nom/prénom/téléphone requis";
    }

    if ($same) {
        // On copie les infos de la personne à prévenir vers personne de confiance
        $d['conf_nom']  = $d['prev_nom'];
        $d['conf_prenom'] = $d['prev_prenom'];
        $d['conf_tel']  = $d['prev_tel'];
        $d['conf_num']  = $d['prev_num'];
        $d['conf_rue']  = $d['prev_rue'];
        $d['conf_ville']= $d['prev_ville'];
        $d['conf_cp']   = $d['prev_cp'];

        $d['nomconf']              = $d['prev_nom'];
        $d['prenomconf']           = $d['prev_prenom'];
        $d['telephoneconf']        = $d['prev_tel'];
        $d['numadresse_persconf']  = $d['prev_num'];
        $d['rueadresse_persconf']  = $d['prev_rue'];
        $d['villeadresse_persconf']= $d['prev_ville'];
        $d['cpadresse_persconf']   = $d['prev_cp'];
    } else {
        // Cas normal : on vérifie personne de confiance séparément
        if (!$d['conf_nom']||!$d['conf_prenom']||!tel_ok($d['conf_tel'])) {
            $errors[]="Personne de confiance : nom/prénom/téléphone requis";
        }
    }

    if (!$errors){
      $_SESSION['preadm']['s2']=$d;
      header('Location: preadm.php?step=3'.($isEdit ? '&id_preadm='.$id_preadm : '')); exit;
    }
  }

  /* Étape 3 */
  if ($step===3) {
    $d = [
      'organisme_ss'=>trim($_POST['organisme_ss'] ?? ''),
      'num_secu'    =>trim($_POST['num_secu'] ?? ''),
      'patient_est_assure'=>(string)($_POST['patient_est_assure'] ?? ''),
      'patient_en_ald'    =>(string)($_POST['patient_en_ald'] ?? ''),
      'nom_mutuelle'=>trim($_POST['nom_mutuelle'] ?? ''),
      'num_adherent'=>trim($_POST['num_adherent'] ?? ''),
    ];
    if (!$d['organisme_ss']) $errors[]="Organisme de sécu requis";
    if ($d['patient_est_assure']==='' || $d['patient_en_ald']==='') $errors[]="Champs assuré/ALD requis";

    $s2=$_SESSION['preadm']['s2'] ?? [];
    $nir_err=null;
    if (!nir_is_valid($d['num_secu'], $s2['civilite'] ?? '', $s2['date_naissance'] ?? '', $nir_err)) {
      $errors[]="Numéro de sécu invalide : $nir_err";
    }

    if (!$errors){
      $_SESSION['preadm']['s3']=$d;
      header('Location: preadm.php?step=4'.($isEdit ? '&id_preadm='.$id_preadm : '')); exit;
    }
  }

  /* Étape 4 : enregistrement */
  if ($step===4) {
    $s1=$_SESSION['preadm']['s1'] ?? [];
    $s2=$_SESSION['preadm']['s2'] ?? [];
    $s3=$_SESSION['preadm']['s3'] ?? [];

    $blob = function($name){
      return (isset($_FILES[$name]) && is_uploaded_file($_FILES[$name]['tmp_name']))
        ? file_get_contents($_FILES[$name]['tmp_name'])
        : null;
    };
    $ci =$blob('carte_identite');
    $vit=$blob('carte_vitale');
    $mut=$blob('carte_mutuelle');
    $liv=$blob('livret_famille');
    $aut=$blob('autorisation_soin');
    $dec=$blob('decision_juge');

    try {
      mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
      $conn->begin_transaction();

      /* Patient upsert */
      foreach (['nom_naissance','nom_epouse','prenom','adresse','ville','email'] as $k) {
        if (isset($s2[$k])) $s2[$k]=substr($s2[$k],0,160);
      }
      $s2['cp']=substr((string)$s2['cp'],0,5);
      $s2['telephone']=substr(digits($s2['telephone']),0,10);

      $st=$conn->prepare("SELECT 1 FROM Patient WHERE num_secu=?");
      $st->bind_param("s",$s3['num_secu']);
      $st->execute();
      $st->store_result();
      $exists=(bool)$st->num_rows;
      $st->close();

      if ($exists){
        $sql="UPDATE Patient SET civilite=?,nom_naissance=?,nom_epouse=?,prenom=?,date_naissance=?,
             adresse=?,cp=?,ville=?,email=?,telephone=? WHERE num_secu=?";
        $st=$conn->prepare($sql);
        $st->bind_param("sssssssssss",
          $s2['civilite'],$s2['nom_naissance'],$s2['nom_epouse'],$s2['prenom'],$s2['date_naissance'],
          $s2['adresse'],$s2['cp'],$s2['ville'],$s2['email'],$s2['telephone'],$s3['num_secu']
        );
        $st->execute(); $st->close();
      } else {
        $sql="INSERT INTO Patient(num_secu,civilite,nom_naissance,nom_epouse,prenom,date_naissance,adresse,cp,ville,email,telephone)
              VALUES(?,?,?,?,?,?,?,?,?,?,?)";
        $st=$conn->prepare($sql);
        $st->bind_param("sssssssssss",
          $s3['num_secu'],$s2['civilite'],$s2['nom_naissance'],$s2['nom_epouse'],$s2['prenom'],
          $s2['date_naissance'],$s2['adresse'],$s2['cp'],$s2['ville'],$s2['email'],$s2['telephone']
        );
        $st->execute(); $st->close();
      }

      /* Couverture sociale upsert (PK = num_secu) */
      $sql="INSERT INTO CouvertureSociale(num_secu,organisme_ss,patient_est_assure,patient_en_ald,nom_mutuelle,num_adherent)
            VALUES(?,?,?,?,?,?)
            ON DUPLICATE KEY UPDATE
              organisme_ss=VALUES(organisme_ss),
              patient_est_assure=VALUES(patient_est_assure),
              patient_en_ald=VALUES(patient_en_ald),
              nom_mutuelle=VALUES(nom_mutuelle),
              num_adherent=VALUES(num_adherent)";
      $st=$conn->prepare($sql);
      $pea = (int)$s3['patient_est_assure'];
      $ald = (int)$s3['patient_en_ald'];
      $st->bind_param("ssiiss",
        $s3['num_secu'],$s3['organisme_ss'],$pea,$ald,$s3['nom_mutuelle'],$s3['num_adherent']
      );
      $st->execute(); $st->close();

      /* Personnes (dedup) */
      $ins_personne = function($n,$p,$t,$num,$rue,$ville,$cp) use($conn){
        $num = strlen($num)? (int)$num : null;
        $t = substr(preg_replace('/\D+/','',$t),0,10);

        // Vérifie si cette personne existe déjà (mêmes coords)
        $sqlCheck = "SELECT id_personne FROM Personne 
                     WHERE nom=? AND prenom=? AND telephone=? AND numadresse <=> ?
                       AND rue=? AND ville=? AND cp=?";
        $st = $conn->prepare($sqlCheck);
        $st->bind_param("sssisss", $n,$p,$t,$num,$rue,$ville,$cp);
        $st->execute();
        $st->bind_result($id_exist);
        if ($st->fetch()) {
          $st->close();
          return $id_exist; // on réutilise la personne existante
        }
        $st->close();

        // Sinon, on insère
        $sql="INSERT INTO Personne (nom,prenom,telephone,numadresse,rue,ville,cp,email)
              VALUES (?,?,?,?,?,?,?,NULL)";
        $st=$conn->prepare($sql);
        $st->bind_param("sssisss",$n,$p,$t,$num,$rue,$ville,$cp);
        $st->execute();
        $id=$st->insert_id;
        $st->close();
        return $id;
      };

      $id_prev=$ins_personne(
        $s2['prev_nom'],$s2['prev_prenom'],$s2['prev_tel'],
        $s2['prev_num'],$s2['prev_rue'],$s2['prev_ville'],$s2['prev_cp']
      );
      $id_conf=$ins_personne(
        $s2['conf_nom'],$s2['conf_prenom'],$s2['conf_tel'],
        $s2['conf_num'],$s2['conf_rue'],$s2['conf_ville'],$s2['conf_cp']
      );

      // PersAPrevenir / PersConfiance : upsert par num_secu
      $sql="INSERT INTO PersAPrevenir(num_secu,id_personne) VALUES(?,?)
            ON DUPLICATE KEY UPDATE id_personne=VALUES(id_personne)";
      $st=$conn->prepare($sql);
      $st->bind_param("si",$s3['num_secu'],$id_prev);
      $st->execute(); $st->close();

      $sql="INSERT INTO PersConfiance(num_secu,id_personne) VALUES(?,?)
            ON DUPLICATE KEY UPDATE id_personne=VALUES(id_personne)";
      $st=$conn->prepare($sql);
      $st->bind_param("si",$s3['num_secu'],$id_conf);
      $st->execute(); $st->close();

      /* PreAdmission : INSERT ou UPDATE selon mode */
      if (empty($s1['id_chambre'])){
        if ($isEdit && !empty($_SESSION['preadm_id'])) {
          $sql="UPDATE PreAdmission
                SET num_secu=?,id_medecin=?,id_type_hosp=?,
                    date_hospitalisation=?,heure_intervention=?,
                    id_personne_conf=?,id_personne_prev=?,statut='EN_COURS'
                WHERE id_preadm=? LIMIT 1";
          $st=$conn->prepare($sql);
          $idPa = (int)$_SESSION['preadm_id'];
          $st->bind_param("siissiii",
            $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],
            $s1['date_hospitalisation'],$s1['heure_intervention'],
            $id_conf,$id_prev,$idPa
          );
        } else {
          $sql="INSERT INTO PreAdmission(num_secu,id_medecin,id_type_hosp,
                                         date_hospitalisation,heure_intervention,
                                         id_personne_conf,id_personne_prev,statut)
                VALUES(?,?,?,?,?,?,?,'EN_COURS')";
          $st=$conn->prepare($sql);
          $st->bind_param("siissii",
            $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],
            $s1['date_hospitalisation'],$s1['heure_intervention'],$id_conf,$id_prev
          );
        }
      } else {
        if ($isEdit && !empty($_SESSION['preadm_id'])) {
          $sql="UPDATE PreAdmission
                SET num_secu=?,id_medecin=?,id_type_hosp=?,id_chambre=?,
                    date_hospitalisation=?,heure_intervention=?,
                    id_personne_conf=?,id_personne_prev=?,statut='EN_COURS'
                WHERE id_preadm=? LIMIT 1";
          $st=$conn->prepare($sql);
          $idPa = (int)$_SESSION['preadm_id'];
          $st->bind_param("siiissiii",
            $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],$s1['id_chambre'],
            $s1['date_hospitalisation'],$s1['heure_intervention'],$id_conf,$id_prev,$idPa
          );
        } else {
          $sql="INSERT INTO PreAdmission(num_secu,id_medecin,id_type_hosp,id_chambre,
                                         date_hospitalisation,heure_intervention,
                                         id_personne_conf,id_personne_prev,statut)
                VALUES(?,?,?,?,?,?,?,?,'EN_COURS')";
          $st=$conn->prepare($sql);
          $st->bind_param("siiissii",
            $s3['num_secu'],$s1['id_medecin'],$s1['id_type_hosp'],$s1['id_chambre'],
            $s1['date_hospitalisation'],$s1['heure_intervention'],$id_conf,$id_prev
          );
        }
      }
      $st->execute(); $st->close();

      /* Documents (upsert sur num_secu) */
      if ($ci!==null || $vit!==null || $mut!==null || $liv!==null || $aut!==null || $dec!==null){
        $sql="INSERT INTO Documents(num_secu,carte_identite,carte_vitale,carte_mutuelle,livret_famille,autorisation_soin,decision_juge)
              VALUES(?,?,?,?,?,?,?)
              ON DUPLICATE KEY UPDATE
                carte_identite=VALUES(carte_identite),
                carte_vitale=VALUES(carte_vitale),
                carte_mutuelle=VALUES(carte_mutuelle),
                livret_famille=VALUES(livret_famille),
                autorisation_soin=VALUES(autorisation_soin),
                decision_juge=VALUES(decision_juge)";
        $st=$conn->prepare($sql);
        $st->bind_param("sssssss", $s3['num_secu'], $ci, $vit, $mut, $liv, $aut, $dec);
        $st->execute(); $st->close();
      }

      $conn->commit();
      unset($_SESSION['preadm'], $_SESSION['preadm_id'], $_SESSION['preadm_loaded']);
      header('Location: preadm_success.php'); exit;

    } catch (Throwable $e) {
      $conn->rollback();
      $errors[] = "Erreur enregistrement : ".$e->getMessage();
      $step=4;
    }
  }
}
?>
<!doctype html>
<html lang="fr">
<head>
  <meta charset="utf-8">
  <title><?= $isEdit ? 'Modifier une pré-admission' : 'Pré-admission' ?> — LPF Clinique</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <style>
    .progress{display:flex;gap:10px;justify-content:center;margin:8px 0 16px}
    .pill{display:flex;align-items:center;gap:8px;padding:8px 12px;border-radius:999px;border:1px solid #d0d7de;background:#f6f8fa;color:#3b4754;font-weight:600}
    .pill .n{width:24px;height:24px;border-radius:50%;display:grid;place-items:center;border:2px solid #cfe1ff;background:#e9f2ff;color:#114aa4;font-weight:700}
    .pill.active{background:#e9f2ff;border-color:#cfe1ff;color:#114aa4}
    .section{background:#fff;border:1px solid #e6e8eb;border-radius:16px;padding:16px;box-shadow:0 10px 28px rgba(31,50,81,.06);margin-bottom:16px}
    .grid2{display:grid;grid-template-columns:1fr 1fr;gap:12px}
    .grid3{display:grid;grid-template-columns:repeat(3,1fr);gap:12px}
    .input,select{padding:10px;border:1px solid #d0d7de;border-radius:10px;background:#fff}
    label{font-size:.9rem;color:#57606a;margin-bottom:4px;display:block}
    .btn-primary{background:#2f81f7;color:#fff;border:none;border-radius:10px;height:42px;padding:0 16px;font-weight:700;cursor:pointer}
    .btn{border:1px solid #d0d7de;border-radius:10px;height:42px;padding:0 14px;background:#fff;cursor:pointer}
    .errors{background:#fde8e7;border:1px solid #f4c7c5;color:#7a271a;border-radius:10px;padding:10px;margin-bottom:12px}
    .muted{color:#57606a}
    .topbar{display:flex;justify-content:space-between;align-items:center;padding:10px 16px;background:#fff;border-bottom:1px solid #e6e8eb}
    .brand-inline{display:flex;align-items:center;gap:8px;font-weight:600}
    .container{max-width:960px;margin:20px auto;padding:0 16px}
  </style>
</head>
<body class="page theme-light">
<header class="topbar">
  <div class="brand-inline">
    <img src="assets/img/LPFS_logo.png" alt="LPF Clinique" style="height:28px">
    <span><?= $isEdit ? 'Modifier une pré-admission' : 'Pré-admission' ?></span>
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

  <form method="post" enctype="multipart/form-data" action="preadm.php?step=<?=$step?><?= $isEdit ? '&id_preadm='.$id_preadm : '' ?>">
    <?php if ($step===1): ?>
      <section class="section">
        <h2>Hospitalisation</h2>
        <div class="grid3">
          <div><label>Date d’hospitalisation *</label><input class="input" type="date" name="date_hospitalisation" value="<?=v('s1','date_hospitalisation')?>" required></div>
          <div><label>Heure de l’intervention</label><input class="input" type="time" name="heure_intervention" value="<?=v('s1','heure_intervention')?>"></div>
          <div>
            <label>Médecin *</label>
            <select name="id_medecin" class="input" required>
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
            <select name="id_type_hosp" class="input" required>
              <option value="">Choix</option>
              <?php foreach($types as $t): ?>
              <option value="<?=$t['id_type_hosp']?>" <?= v('s1','id_type_hosp')==$t['id_type_hosp']?'selected':'' ?>><?=h($t['libelle'])?></option>
              <?php endforeach; ?>
            </select>
          </div>
          <div>
            <label>Chambre particulière ?</label>
            <select name="id_chambre" class="input">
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
        <h2>Informations patient</h2>
        <div class="grid3">
          <div><label>Civilité *</label>
            <select name="civilite" class="input" required>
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

        <div style="margin:8px 0 12px;">
          <label style="display:flex;align-items:center;gap:8px;font-size:.9rem;">
            <input type="checkbox" name="same_contact_conf" value="1"
                   <?= v('s2','same_contact_conf') ? 'checked' : '' ?>>
            Utiliser la même personne que la personne à prévenir
          </label>
          <p class="muted" style="margin:4px 0 0;font-size:.8rem;">
            Si coché, la personne de confiance sera identique à la personne à prévenir.
          </p>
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
        <h2>Couverture sociale</h2>
        <div class="grid2">
          <div><label>Organisme de sécu *</label><input class="input" name="organisme_ss" value="<?=v('s3','organisme_ss')?>" required></div>
          <div><label>Numéro de sécurité sociale *</label>
            <input class="input" name="num_secu" value="<?=v('s3','num_secu')?>" placeholder="15 chiffres" required pattern="\d{15}">
          </div>
        </div>
        <div class="grid3" style="margin-top:10px">
          <div><label>Le patient est-il l’assuré ? *</label>
            <select name="patient_est_assure" class="input" required>
              <option value="">Choix</option>
              <option value="1" <?=v('s3','patient_est_assure')==='1'?'selected':''?>>Oui</option>
              <option value="0" <?=v('s3','patient_est_assure')==='0'?'selected':''?>>Non</option>
            </select>
          </div>
          <div><label>Patient en ALD ? *</label>
            <select name="patient_en_ald" class="input" required>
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
        <h2>Pièces à joindre</h2>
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
      <div><?php if($step>1): ?><button class="btn" type="submit" name="nav_prev" value="1">← Précédent</button><?php endif; ?></div>
      <div>
        <?php if($step<4): ?>
          <button class="btn btn-primary" type="submit">Suivant →</button>
        <?php else: ?>
          <button class="btn btn-primary" type="submit"><?= $isEdit ? 'Enregistrer les modifications' : 'Valider' ?></button>
        <?php endif; ?>
      </div>
    </div>
  </form>
</main>
<script src="assets/js/preadm.js"></script>
</body>
</html>