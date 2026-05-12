<?php
/**
 * dashboard_membre.php — Espace personnel du membre
 */

session_start();
require_once 'db.php';

// ── Sécurité : authentification ───────────────────────────
if (empty($_SESSION['user'])) {
    header('Location: login.php');
    exit;
}
if ($_SESSION['user']['role'] === 'admin') {
    header('Location: index.php');
    exit;
}

$membreId = (int)$_SESSION['user']['membre_id'];
$db       = getDB();

// ── Traitement : Effectuer un versement ───────────────────
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verser') {
    $tontineId    = (int)($_POST['tontine_id']    ?? 0);
    $montant      = (float)($_POST['montant']      ?? 0);
    $typePaiement = $_POST['type_paiement']         ?? '';
    $reference    = trim($_POST['reference']        ?? '');

    $typesValides = ['especes', 'orange_money', 'mtn_money', 'virement'];
    $preuvePath   = null;
    $erreur       = null;

    // ── Validation de base ────────────────────────────────
    if ($tontineId <= 0 || $montant <= 0) {
        $erreur = 'Montant ou tontine invalide.';
    } elseif (!in_array($typePaiement, $typesValides)) {
        $erreur = 'Type de paiement invalide.';
    }

    // ── Upload preuve (obligatoire sauf espèces) ──────────
    if (!$erreur && $typePaiement !== 'especes') {
        if (empty($_FILES['preuve']['name'])) {
            $erreur = 'Veuillez joindre une preuve de paiement.';
        } else {
            $file    = $_FILES['preuve'];
            $maxSize = 5 * 1024 * 1024;
            $extsOk  = ['jpg', 'jpeg', 'png', 'pdf'];
            $ext     = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));

            if ($file['size'] > $maxSize) {
                $erreur = 'Fichier trop volumineux (5 Mo max).';
            } elseif (!in_array($ext, $extsOk)) {
                $erreur = 'Format accepté : JPG, PNG, PDF.';
            } elseif ($file['error'] !== UPLOAD_ERR_OK) {
                $erreur = 'Erreur lors du téléversement.';
            } else {
                $uploadDir = 'uploads/preuves/';
                if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
                $newName = 'preuve_' . $membreId . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!move_uploaded_file($file['tmp_name'], $uploadDir . $newName)) {
                    $erreur = 'Impossible de sauvegarder le fichier.';
                } else {
                    $preuvePath = $uploadDir . $newName;
                }
            }
        }
    }

    // ── Insertion en base (statut = en_attente) ───────────
    if (!$erreur) {
        $stmt = $db->prepare(
            "INSERT INTO cotisations
             (membre_id, tontine_id, montant, type_paiement, reference_paiement, preuve_paiement, date_paiement, statut)
             VALUES (?, ?, ?, ?, ?, ?, NOW(), 'en_attente')"
        );
        $stmt->bind_param('iidsss', $membreId, $tontineId, $montant, $typePaiement, $reference, $preuvePath);

        if ($stmt->execute()) {
            $cotisationId = $db->insert_id;

            // ── Notification au membre ────────────────────
            $labels = [
                'especes'      => 'Espèces',
                'orange_money' => 'Orange Money',
                'mtn_money'    => 'MTN Mobile Money',
                'virement'     => 'Virement bancaire',
            ];
            $labelMode  = $labels[$typePaiement] ?? $typePaiement;
            $montantFmt = number_format($montant, 0, ',', ' ');

            // Récupérer le nom de la tontine
            $tontineRow  = $db->query("SELECT nom FROM tontines WHERE id=$tontineId LIMIT 1")->fetch_assoc();
            $tontineNom  = $tontineRow['nom'] ?? 'Tontine #' . $tontineId;
            $tontineNomE = $db->real_escape_string($tontineNom);

            $notifMembreMsg = $db->real_escape_string(
                "Votre versement de {$montantFmt} FCFA via {$labelMode} pour la tontine « {$tontineNom} » a bien été reçu et est en attente de validation par l'administrateur."
            );
            $db->query("INSERT INTO notifications (membre_id, titre, message, type)
                        VALUES ($membreId, 'Versement en attente ⏳', '$notifMembreMsg', 'info')");

            // ── Notification aux administrateurs ──────────
            // Adapte la requête selon ta table d'utilisateurs admin
            // Option A : admins stockés dans la table membres avec un champ role
            $membreNomE = $db->real_escape_string(
                ($_SESSION['user']['prenom'] ?? '') . ' ' . ($_SESSION['user']['nom'] ?? '')
            );
            $notifAdminMsg = $db->real_escape_string(
                "Le membre {$membreNomE} a soumis un versement de {$montantFmt} FCFA via {$labelMode} pour la tontine « {$tontineNom} ». Référence cotisation : #{$cotisationId}. Merci de valider ou rejeter ce paiement."
            );

            // Insère une notification pour chaque admin trouvé
            // (adapte la condition WHERE selon ton schéma)
            $db->query("INSERT INTO notifications (membre_id, titre, message, type)
                        SELECT m.id,
                               'Nouveau versement à valider 🔔',
                               '$notifAdminMsg',
                               'warning'
                        FROM membres m
                        WHERE m.role = 'admin'
                           OR m.id IN (SELECT membre_id FROM users WHERE role = 'admin' AND membre_id IS NOT NULL)
                        LIMIT 10");

            $flash = ['type' => 'success', 'text' => "Versement de {$montantFmt} FCFA soumis avec succès — en attente de validation par l'administrateur."];
        } else {
            if ($preuvePath && file_exists($preuvePath)) unlink($preuvePath);
            $flash = ['type' => 'error', 'text' => "Erreur lors de l'enregistrement du versement."];
        }
    } else {
        $flash = ['type' => 'error', 'text' => $erreur];
    }
}

// ── Marquer les notifications comme lues ─────────────────
if (isset($_GET['mark_read'])) {
    $db->query("UPDATE notifications SET lu=1 WHERE membre_id=$membreId AND lu=0");
    header('Location: dashboard_membre.php');
    exit;
}

// ── Données du membre ─────────────────────────────────────
$membre = $db->query("SELECT * FROM membres WHERE id=$membreId LIMIT 1")->fetch_assoc();

if (!$membre) {
    session_destroy();
    header('Location: login.php?reason=invalid_account');
    exit;
}

// Tontines du membre
$tontinesRes = $db->query("
    SELECT t.id, t.nom, t.montant_cotisation, t.frequence, t.statut,
           COALESCE(SUM(c.montant), 0) as total_verse,
           COUNT(c.id) as nb_cotisations
    FROM tontines t
    JOIN cotisations c ON c.tontine_id = t.id AND c.membre_id = $membreId AND c.statut IN ('payee','en_attente')
    WHERE t.id IN (SELECT DISTINCT tontine_id FROM cotisations WHERE membre_id=$membreId)
    GROUP BY t.id
    UNION
    SELECT t.id, t.nom, t.montant_cotisation, t.frequence, t.statut, 0, 0
    FROM tontines t
    WHERE t.id IN (SELECT DISTINCT tontine_id FROM tours WHERE membre_id=$membreId)
      AND t.id NOT IN (SELECT DISTINCT tontine_id FROM cotisations WHERE membre_id=$membreId)
    GROUP BY t.id
");
$tontines = [];
while ($row = $tontinesRes->fetch_assoc()) $tontines[] = $row;

// Toutes les tontines actives pour le formulaire
$tontinesActives = $db->query("SELECT id, nom, montant_cotisation FROM tontines WHERE statut='active' ORDER BY nom");

// Dernières cotisations du membre (tous statuts)
$mesCotisations = $db->query("
    SELECT c.montant, c.date_paiement, c.statut, c.type_paiement, t.nom as tontine_nom
    FROM cotisations c
    JOIN tontines t ON c.tontine_id = t.id
    WHERE c.membre_id = $membreId
    ORDER BY c.date_paiement DESC LIMIT 15
");

// Prochain tour du membre
$prochainTour = $db->query("
    SELECT t.date_prevue, t.statut, t.montant_recu, ton.nom as tontine_nom
    FROM tours t
    JOIN tontines ton ON t.tontine_id = ton.id
    WHERE t.membre_id = $membreId AND t.statut='en_attente'
    ORDER BY t.date_prevue ASC LIMIT 1
")->fetch_assoc();

// Statistiques du membre
$statsRes = $db->query("
    SELECT
        COALESCE(SUM(CASE WHEN statut='payee'       THEN montant END), 0) as total_verse,
        COUNT(CASE WHEN statut='payee'       THEN 1 END)                  as nb_paiements,
        COUNT(CASE WHEN statut='retard'      THEN 1 END)                  as nb_retards,
        COUNT(CASE WHEN statut='en_attente'  THEN 1 END)                  as nb_en_attente
    FROM cotisations WHERE membre_id = $membreId
")->fetch_assoc();

$totalRecu = $db->query("
    SELECT COALESCE(SUM(montant_recu),0) as n FROM tours
    WHERE membre_id=$membreId AND statut='effectue'
")->fetch_assoc()['n'];

// Notifications du membre
$notifsNonLues = (int)$db->query(
    "SELECT COUNT(*) as n FROM notifications WHERE membre_id=$membreId AND lu=0"
)->fetch_assoc()['n'];

$notifications = $db->query("
    SELECT * FROM notifications WHERE membre_id=$membreId
    ORDER BY lu ASC, created_at DESC LIMIT 20
");
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Espace — TontineManager</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,700;1,9..144,400&display=swap');

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --ink:        #070c16;
  --surface:    #ffffff;
  --bg:         #f2f5fb;
  --bg2:        #eaeff8;
  --accent:     #1a6cff;
  --accent-dim: rgba(26,108,255,.12);
  --gold:       #f0b429;
  --gold-dim:   rgba(240,180,41,.12);
  --green:      #10b981;
  --green-dim:  rgba(16,185,129,.12);
  --red:        #ef4444;
  --red-dim:    rgba(239,68,68,.1);
  --orange:     #f97316;
  --orange-dim: rgba(249,115,22,.12);
  --text:       #1e2635;
  --muted:      #7a8aa3;
  --border:     #dfe5f0;
  --radius:     14px;
  --sidebar-w:  260px;
  --transition: .25s cubic-bezier(.4,0,.2,1);
  --shadow:     0 4px 20px rgba(7,12,22,.08);
  --shadow-md:  0 8px 32px rgba(7,12,22,.13);
}

html, body { height: 100%; font-family: 'Outfit', sans-serif; background: var(--bg); color: var(--text); }

/* ══ LAYOUT ══════════════════════════════════════════════ */
.layout { display: flex; min-height: 100vh; }

/* ── Sidebar ─────────────────────────────────────────────── */
.sidebar {
  width: var(--sidebar-w);
  background: var(--ink);
  display: flex; flex-direction: column;
  position: fixed; inset-block: 0; left: 0;
  z-index: 100; transition: transform var(--transition); overflow: hidden;
}
.sidebar::before {
  content: ''; position: absolute;
  width: 300px; height: 300px; border-radius: 50%;
  background: radial-gradient(circle, rgba(26,108,255,.15) 0%, transparent 65%);
  bottom: -80px; right: -100px; pointer-events: none;
}
.sidebar-logo {
  padding: 1.5rem 1.4rem;
  display: flex; align-items: center; gap: .75rem;
  border-bottom: 1px solid rgba(255,255,255,.07);
}
.logo-icon {
  width: 38px; height: 38px;
  background: linear-gradient(135deg, var(--gold), #f97316);
  border-radius: 10px; display: grid; place-items: center;
  font-size: 1rem; color: #fff;
  box-shadow: 0 4px 14px rgba(240,180,41,.3); flex-shrink: 0;
}
.logo-text { font-family: 'Fraunces', serif; font-weight: 700; font-size: 1rem; color: #fff; line-height: 1.2; letter-spacing: -.02em; }
.logo-sub  { font-size: .68rem; color: rgba(255,255,255,.4); }

.sidebar-user {
  padding: 1.2rem 1.4rem;
  display: flex; align-items: center; gap: .75rem;
  border-bottom: 1px solid rgba(255,255,255,.07);
}
.user-avatar {
  width: 42px; height: 42px; border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), #7c3aed);
  display: grid; place-items: center;
  font-weight: 700; font-size: .88rem; color: #fff; flex-shrink: 0;
  border: 2px solid rgba(255,255,255,.15);
}
.user-name { font-weight: 600; font-size: .88rem; color: #fff; }
.user-role { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: .1rem; }

.sidebar-nav { flex: 1; padding: 1rem 0; overflow-y: auto; }
.nav-section { padding: .5rem 1.4rem .25rem; font-size: .65rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.25); }
.nav-item {
  display: flex; align-items: center; gap: .75rem;
  padding: .7rem 1.4rem; font-size: .87rem; font-weight: 500;
  color: rgba(255,255,255,.55); cursor: pointer;
  transition: all var(--transition); position: relative;
  text-decoration: none; border: none; background: none; width: 100%; text-align: left;
}
.nav-item:hover  { color: #fff; background: rgba(255,255,255,.06); }
.nav-item.active { color: #fff; background: rgba(26,108,255,.25); border-right: 3px solid var(--accent); }
.nav-item.active i { color: var(--accent); }
.nav-item i { width: 18px; text-align: center; font-size: .88rem; }
.nav-badge {
  margin-left: auto; background: var(--red); color: #fff;
  font-size: .65rem; font-weight: 700;
  padding: .1rem .4rem; border-radius: 50px; min-width: 18px; text-align: center;
}
.sidebar-bottom { padding: 1rem 1.4rem; border-top: 1px solid rgba(255,255,255,.07); }
.btn-logout {
  display: flex; align-items: center; gap: .6rem;
  width: 100%; padding: .65rem 1rem;
  background: rgba(239,68,68,.12); color: #fca5a5;
  border: 1px solid rgba(239,68,68,.2); border-radius: 9px;
  font-family: 'Outfit', sans-serif; font-size: .85rem; font-weight: 500;
  cursor: pointer; transition: all var(--transition); text-decoration: none;
}
.btn-logout:hover { background: rgba(239,68,68,.22); color: #fff; }

/* ── Main ────────────────────────────────────────────────── */
.main { margin-left: var(--sidebar-w); flex: 1; display: flex; flex-direction: column; min-height: 100vh; }

/* ── Topbar ──────────────────────────────────────────────── */
.topbar {
  background: var(--surface); border-bottom: 1px solid var(--border);
  padding: .9rem 1.75rem;
  display: flex; align-items: center; justify-content: space-between;
  position: sticky; top: 0; z-index: 50;
  box-shadow: 0 1px 8px rgba(7,12,22,.05);
}
.topbar-title { font-family: 'Fraunces', serif; font-size: 1.1rem; font-weight: 700; color: var(--ink); letter-spacing: -.02em; }
.topbar-sub   { font-size: .8rem; color: var(--muted); margin-top: .1rem; }
.topbar-actions { display: flex; align-items: center; gap: .75rem; }
.notif-btn {
  position: relative; width: 38px; height: 38px; border-radius: 10px;
  border: 1.5px solid var(--border); background: var(--surface);
  display: grid; place-items: center;
  cursor: pointer; color: var(--muted); font-size: .9rem;
  transition: all var(--transition);
}
.notif-btn:hover { border-color: var(--accent); color: var(--accent); background: var(--accent-dim); }
.notif-dot {
  position: absolute; top: -3px; right: -3px;
  width: 16px; height: 16px;
  background: var(--red); border: 2px solid #fff; border-radius: 50%;
  font-size: .58rem; font-weight: 700; color: #fff; display: grid; place-items: center;
}
.btn-verser {
  display: inline-flex; align-items: center; gap: .4rem;
  padding: .6rem 1.25rem; background: var(--accent); color: #fff;
  border: none; border-radius: 9px;
  font-family: 'Outfit', sans-serif; font-size: .85rem; font-weight: 600;
  cursor: pointer; transition: all var(--transition);
  box-shadow: 0 4px 14px rgba(26,108,255,.3);
}
.btn-verser:hover { background: #1455d8; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(26,108,255,.4); }

/* ── Page body ───────────────────────────────────────────── */
.page-body { padding: 1.75rem; flex: 1; }
.section { display: none; }
.section.active { display: block; animation: fadeSection .35s ease both; }
@keyframes fadeSection { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:none; } }

/* ── Welcome banner ──────────────────────────────────────── */
.welcome-banner {
  background: linear-gradient(135deg, var(--ink) 0%, #162240 100%);
  border-radius: var(--radius); padding: 1.75rem 2rem;
  display: flex; align-items: center; justify-content: space-between; gap: 1rem;
  margin-bottom: 1.5rem; position: relative; overflow: hidden;
}
.welcome-banner::before {
  content: ''; position: absolute; width: 250px; height: 250px; border-radius: 50%;
  background: radial-gradient(circle, rgba(26,108,255,.2), transparent 65%); right: -50px; top: -80px;
}
.welcome-banner::after {
  content: ''; position: absolute; width: 150px; height: 150px; border-radius: 50%;
  background: radial-gradient(circle, rgba(240,180,41,.15), transparent 65%); right: 150px; bottom: -50px;
}
.wb-text { position: relative; z-index: 1; }
.wb-hello { font-size: .85rem; color: rgba(255,255,255,.5); margin-bottom: .3rem; }
.wb-name  { font-family: 'Fraunces', serif; font-size: 1.6rem; font-weight: 700; color: #fff; letter-spacing: -.03em; }
.wb-desc  { font-size: .85rem; color: rgba(255,255,255,.45); margin-top: .3rem; }
.wb-action { position: relative; z-index: 1; }
.wb-cta {
  display: inline-flex; align-items: center; gap: .5rem;
  padding: .7rem 1.4rem; background: var(--gold); color: var(--ink);
  border: none; border-radius: 9px;
  font-family: 'Outfit', sans-serif; font-weight: 700; font-size: .88rem;
  cursor: pointer; box-shadow: 0 4px 16px rgba(240,180,41,.4);
  transition: all var(--transition); white-space: nowrap;
}
.wb-cta:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(240,180,41,.5); }

/* ── Stats ───────────────────────────────────────────────── */
.stats-row {
  display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
  gap: 1rem; margin-bottom: 1.5rem;
}
.stat-tile {
  background: var(--surface); border: 1px solid var(--border);
  border-radius: var(--radius); padding: 1.2rem;
  display: flex; align-items: center; gap: 1rem;
  transition: transform var(--transition), box-shadow var(--transition);
  animation: slideUp .4s ease both;
}
.stat-tile:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
.stat-tile:nth-child(2) { animation-delay: .07s; }
.stat-tile:nth-child(3) { animation-delay: .14s; }
.stat-tile:nth-child(4) { animation-delay: .21s; }
.stat-tile:nth-child(5) { animation-delay: .28s; }
.st-icon { width: 44px; height: 44px; border-radius: 11px; display: grid; place-items: center; font-size: 1.1rem; flex-shrink: 0; }
.st-icon.blue   { background: var(--accent-dim);  color: var(--accent); }
.st-icon.gold   { background: var(--gold-dim);     color: var(--gold); }
.st-icon.green  { background: var(--green-dim);    color: var(--green); }
.st-icon.red    { background: var(--red-dim);      color: var(--red); }
.st-icon.orange { background: var(--orange-dim);   color: var(--orange); }
.st-val { font-weight: 700; font-size: 1.4rem; color: var(--ink); line-height: 1; }
.st-lbl { font-size: .75rem; color: var(--muted); margin-top: .2rem; }

/* ── Alerte paiements en attente ─────────────────────────── */
.pending-alert {
  background: linear-gradient(135deg, #fff7ed, #ffedd5);
  border: 1px solid #fed7aa; border-radius: var(--radius);
  padding: 1rem 1.4rem; display: flex; align-items: center; gap: 1rem;
  margin-bottom: 1.5rem;
}
.pa-icon {
  width: 42px; height: 42px; border-radius: 11px;
  background: linear-gradient(135deg, #f97316, #ea580c);
  display: grid; place-items: center;
  color: #fff; font-size: 1.1rem; flex-shrink: 0;
  box-shadow: 0 4px 12px rgba(249,115,22,.3);
}
.pa-title { font-weight: 700; font-size: .9rem; color: #c2410c; }
.pa-sub   { font-size: .78rem; color: #ea580c; margin-top: .15rem; }

/* ── Next tour ───────────────────────────────────────────── */
.next-tour-card {
  background: linear-gradient(135deg, #ecfdf5, #d1fae5);
  border: 1px solid #a7f3d0; border-radius: var(--radius);
  padding: 1.25rem 1.4rem; display: flex; align-items: center; gap: 1rem;
  margin-bottom: 1.5rem;
}
.nt-icon {
  width: 50px; height: 50px; border-radius: 12px;
  background: linear-gradient(135deg, #10b981, #059669);
  display: grid; place-items: center; color: #fff; font-size: 1.3rem;
  box-shadow: 0 4px 14px rgba(16,185,129,.35); flex-shrink: 0;
}
.nt-title { font-weight: 700; font-size: .95rem; color: #065f46; }
.nt-sub   { font-size: .8rem; color: #059669; margin-top: .2rem; }
.nt-date  {
  margin-left: auto; background: #fff;
  border: 1px solid #a7f3d0; border-radius: 8px;
  padding: .4rem .85rem; font-weight: 700; font-size: .88rem;
  color: #065f46; white-space: nowrap;
}

/* ── Tontines ────────────────────────────────────────────── */
.tontines-grid { display: grid; grid-template-columns: repeat(auto-fill, minmax(260px, 1fr)); gap: 1rem; margin-bottom: 1.5rem; }
.tontine-card {
  background: var(--surface); border: 1px solid var(--border);
  border-radius: var(--radius); overflow: hidden;
  transition: transform var(--transition), box-shadow var(--transition);
  animation: slideUp .4s ease both;
}
.tontine-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
.tc-header { background: linear-gradient(135deg, var(--ink), #162240); padding: 1.1rem 1.25rem; display: flex; align-items: center; gap: .75rem; }
.tc-icon   { width: 36px; height: 36px; border-radius: 9px; background: rgba(240,180,41,.2); color: var(--gold); display: grid; place-items: center; font-size: .9rem; }
.tc-name   { font-weight: 700; font-size: .9rem; color: #fff; }
.tc-freq   { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: .1rem; }
.tc-body   { padding: 1.1rem 1.25rem; }
.tc-stat-row   { display: flex; justify-content: space-between; margin-bottom: .6rem; }
.tc-stat-lbl   { font-size: .75rem; color: var(--muted); }
.tc-stat-val   { font-weight: 600; font-size: .83rem; color: var(--text); }
.tc-progress-wrap { margin-top: .75rem; }
.tc-progress-bar  { height: 6px; background: var(--bg2); border-radius: 3px; overflow: hidden; }
.tc-progress-fill { height: 100%; background: linear-gradient(90deg, var(--accent), var(--green)); border-radius: 3px; transition: width 1s ease; }

/* ── Card box ────────────────────────────────────────────── */
.card-box { background: var(--surface); border: 1px solid var(--border); border-radius: var(--radius); overflow: hidden; box-shadow: var(--shadow); }
.cb-header {
  padding: 1rem 1.4rem; border-bottom: 1px solid var(--border);
  font-weight: 700; font-size: .9rem; display: flex; align-items: center; gap: .5rem;
}
.cb-header i { opacity: .7; }
.cb-body { padding: 1.4rem; }

/* ── Versement form ──────────────────────────────────────── */
.verser-layout { display: grid; grid-template-columns: 1fr 360px; gap: 1.25rem; align-items: start; }
@media (max-width: 900px) { .verser-layout { grid-template-columns: 1fr; } }
.v-field   { margin-bottom: 1.2rem; }
.v-label   { display: block; font-size: .78rem; font-weight: 700; letter-spacing: .06em; text-transform: uppercase; color: var(--muted); margin-bottom: .5rem; }
.v-input, .v-select {
  width: 100%; padding: .75rem 1rem;
  border: 1.5px solid var(--border); border-radius: 10px;
  font-family: 'Outfit', sans-serif; font-size: .93rem; color: var(--text);
  background: #fff; outline: none;
  transition: border-color var(--transition), box-shadow var(--transition);
}
.v-input:focus, .v-select:focus { border-color: var(--accent); box-shadow: 0 0 0 3px rgba(26,108,255,.11); }
.v-amount-wrap { position: relative; }
.v-currency { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); font-weight: 700; font-size: .8rem; color: var(--muted); }
.v-hint { font-size: .75rem; color: var(--muted); margin-top: .4rem; }
.btn-submit-verser {
  width: 100%; padding: .85rem;
  background: linear-gradient(135deg, var(--accent), #0050d8);
  color: #fff; border: none; border-radius: 10px;
  font-family: 'Outfit', sans-serif; font-size: .93rem; font-weight: 700;
  cursor: pointer; box-shadow: 0 4px 16px rgba(26,108,255,.3);
  transition: all var(--transition);
  display: flex; align-items: center; justify-content: center; gap: .5rem;
}
.btn-submit-verser:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(26,108,255,.45); }
.recap-box { background: var(--bg); border: 1px solid var(--border); border-radius: 10px; padding: 1rem 1.1rem; margin-bottom: 1.4rem; }
.recap-line { display: flex; justify-content: space-between; align-items: center; margin-bottom: .5rem; font-size: .85rem; }
.recap-line:last-child { margin: 0; padding-top: .5rem; border-top: 1px dashed var(--border); }
.recap-line .rl-lbl { color: var(--muted); }
.recap-line .rl-val { font-weight: 600; }
.recap-line.total .rl-val { color: var(--accent); font-size: 1rem; }

/* ── Cotisations list ────────────────────────────────────── */
.cotis-list { list-style: none; }
.cotis-item {
  display: flex; align-items: center; gap: .85rem;
  padding: .85rem 0; border-bottom: 1px solid var(--border);
  animation: slideUp .3s ease both;
}
.cotis-item:last-child { border-bottom: none; }
.ci-icon { width: 36px; height: 36px; border-radius: 9px; display: grid; place-items: center; font-size: .85rem; flex-shrink: 0; }
.ci-icon.payee      { background: var(--green-dim);  color: var(--green); }
.ci-icon.retard     { background: var(--red-dim);    color: var(--red); }
.ci-icon.en_attente { background: var(--orange-dim); color: var(--orange); }
.ci-tontine { font-size: .82rem; font-weight: 600; color: var(--text); }
.ci-date    { font-size: .73rem; color: var(--muted); margin-top: .1rem; }
.ci-montant { margin-left: auto; font-weight: 700; font-size: .88rem; color: var(--green); }
.ci-badge   { padding: .18rem .55rem; border-radius: 50px; font-size: .68rem; font-weight: 700; white-space: nowrap; }
.ci-badge.payee      { background: var(--green-dim);  color: #065f46; }
.ci-badge.retard     { background: var(--red-dim);    color: #7f1d1d; }
.ci-badge.en_attente { background: var(--orange-dim); color: #9a3412; }

/* ── Notifications ───────────────────────────────────────── */
.notif-list { list-style: none; }
.notif-item {
  display: flex; align-items: flex-start; gap: .85rem;
  padding: 1rem 1.1rem; border-bottom: 1px solid var(--border);
  transition: background var(--transition); animation: slideUp .35s ease both;
}
.notif-item:last-child { border-bottom: none; }
.notif-item.unread { background: linear-gradient(90deg, rgba(26,108,255,.04), transparent); }
.notif-item:hover  { background: #f5f8ff; }
.ni-dot  { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); flex-shrink: 0; margin-top: .45rem; }
.ni-dot.read { background: var(--border); }
.ni-icon { width: 38px; height: 38px; border-radius: 10px; display: grid; place-items: center; font-size: .88rem; flex-shrink: 0; }
.ni-icon.success { background: var(--green-dim);  color: var(--green); }
.ni-icon.info    { background: var(--accent-dim); color: var(--accent); }
.ni-icon.warning { background: var(--gold-dim);   color: var(--gold); }
.ni-icon.danger  { background: var(--red-dim);    color: var(--red); }
.ni-title { font-weight: 700; font-size: .88rem; color: var(--text); }
.ni-msg   { font-size: .8rem; color: var(--muted); margin-top: .2rem; line-height: 1.5; }
.ni-time  { font-size: .72rem; color: var(--muted); margin-top: .35rem; }
.mark-all-btn {
  display: inline-flex; align-items: center; gap: .35rem;
  padding: .42rem .9rem; background: var(--accent-dim); color: var(--accent);
  border: 1px solid rgba(26,108,255,.25); border-radius: 7px;
  font-family: 'Outfit', sans-serif; font-size: .78rem; font-weight: 600;
  cursor: pointer; text-decoration: none; transition: all var(--transition);
}
.mark-all-btn:hover { background: var(--accent); color: #fff; }

/* ── Modal déconnexion ───────────────────────────────────── */
.modal-bg {
  position: fixed; inset: 0; z-index: 9000;
  background: rgba(7,12,22,.6); backdrop-filter: blur(5px);
  display: flex; align-items: center; justify-content: center;
  opacity: 0; visibility: hidden; transition: all .22s ease;
}
.modal-bg.show { opacity: 1; visibility: visible; }
.modal-box {
  background: #fff; border-radius: 20px;
  padding: 2rem 2rem 1.7rem; width: 340px; max-width: 92vw;
  box-shadow: 0 32px 80px rgba(7,12,22,.25);
  transform: scale(.93) translateY(10px);
  transition: transform .25s cubic-bezier(.34,1.56,.64,1);
  text-align: center;
}
.modal-bg.show .modal-box { transform: scale(1) translateY(0); }
.modal-ico-wrap {
  width: 64px; height: 64px; border-radius: 18px; margin: 0 auto 1.1rem;
  background: var(--red-dim); border: 1px solid rgba(239,68,68,.2);
  display: grid; place-items: center; font-size: 1.55rem; color: var(--red);
}
.modal-box h3   { font-size: 1.1rem; font-weight: 800; color: var(--ink); margin-bottom: .4rem; }
.modal-box p    { font-size: .83rem; color: var(--muted); line-height: 1.6; margin-bottom: 1.1rem; }
.modal-user-tag {
  display: inline-flex; align-items: center; gap: .45rem;
  background: var(--bg); border: 1px solid var(--border);
  border-radius: 50px; padding: .3rem .85rem .3rem .4rem;
  font-size: .8rem; font-weight: 700; color: var(--text); margin-bottom: 1.3rem;
}
.mut-av {
  width: 24px; height: 24px; border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), #7c3aed);
  display: grid; place-items: center; font-size: .6rem; font-weight: 700; color: #fff;
}
.modal-btns { display: flex; gap: .7rem; }
.btn-cancel-m {
  flex: 1; padding: .65rem; border-radius: 10px;
  background: var(--bg); border: 1.5px solid var(--border);
  color: var(--muted); font-family: 'Outfit', sans-serif;
  font-size: .85rem; font-weight: 700; cursor: pointer;
  transition: all var(--transition);
}
.btn-cancel-m:hover { background: var(--bg2); color: var(--text); }
.btn-confirm-logout {
  flex: 1; padding: .65rem; border-radius: 10px;
  background: linear-gradient(135deg, #ef4444, #b91c1c); border: none;
  color: #fff; font-family: 'Outfit', sans-serif;
  font-size: .85rem; font-weight: 700; cursor: pointer;
  box-shadow: 0 4px 18px rgba(239,68,68,.3);
  display: flex; align-items: center; justify-content: center; gap: .4rem;
  transition: all var(--transition); text-decoration: none;
}
.btn-confirm-logout:hover { box-shadow: 0 6px 24px rgba(239,68,68,.45); transform: translateY(-1px); }
.btn-spin { display: none; width: 14px; height: 14px; border: 2px solid rgba(255,255,255,.3); border-top-color: #fff; border-radius: 50%; animation: spin .6s linear infinite; }
.btn-confirm-logout.loading .btn-ltxt { display: none; }
.btn-confirm-logout.loading .btn-spin { display: block; }
@keyframes spin { to { transform: rotate(360deg); } }

/* ── Toast ───────────────────────────────────────────────── */
#toast-container { position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 9999; display: flex; flex-direction: column; gap: .5rem; }
.toast-msg {
  display: flex; align-items: center; gap: .75rem;
  padding: .85rem 1.25rem; background: var(--ink); color: #fff;
  border-radius: 12px; font-size: .88rem; box-shadow: var(--shadow-md);
  min-width: 280px; animation: toastIn .35s cubic-bezier(.34,1.56,.64,1) both;
}
.toast-msg.success { border-left: 4px solid var(--green); }
.toast-msg.error   { border-left: 4px solid var(--red); }
.toast-msg.out     { animation: toastOut .3s ease forwards; }

/* ── Mobile ──────────────────────────────────────────────── */
.menu-toggle {
  display: none; width: 38px; height: 38px; border-radius: 9px;
  border: 1.5px solid var(--border); background: var(--surface);
  cursor: pointer; color: var(--text); font-size: .9rem; place-items: center;
}
.sidebar-overlay { display: none; position: fixed; inset: 0; background: rgba(7,12,22,.5); z-index: 99; backdrop-filter: blur(2px); }

/* ── Filter buttons ──────────────────────────────────────── */
.filter-btn {
  padding: .3rem .8rem; border-radius: 50px;
  border: 1.5px solid var(--border); background: var(--surface);
  font-family: 'Outfit', sans-serif; font-size: .78rem; font-weight: 600;
  color: var(--muted); cursor: pointer; transition: all var(--transition);
}
.filter-btn.active, .filter-btn:hover {
  border-color: var(--accent); background: var(--accent-dim); color: var(--accent);
}

/* ── Responsive ──────────────────────────────────────────── */
@media (max-width: 768px) {
  .sidebar { transform: translateX(-100%); }
  .sidebar.open { transform: translateX(0); }
  .sidebar-overlay.show { display: block; }
  .main { margin-left: 0; }
  .menu-toggle { display: grid; }
  .welcome-banner { flex-direction: column; align-items: flex-start; }
  .stats-row { grid-template-columns: 1fr 1fr; }
  .page-body { padding: 1.1rem; }
}
@media (max-width: 420px) { .stats-row { grid-template-columns: 1fr; } }

/* ── Keyframes ───────────────────────────────────────────── */
@keyframes slideUp  { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }
@keyframes toastIn  { from { opacity:0; transform:translateX(30px) scale(.9); } to { opacity:1; transform:none; } }
@keyframes toastOut { to   { opacity:0; transform:translateX(30px); } }
</style>
</head>
<body>

<!-- ══ MODAL DÉCONNEXION ═══════════════════════════════════ -->
<div class="modal-bg" id="logoutModal" role="dialog" aria-modal="true">
  <div class="modal-box">
    <div class="modal-ico-wrap"><i class="fas fa-right-from-bracket"></i></div>
    <h3>Déconnexion</h3>
    <p>Vous êtes sur le point de quitter votre espace membre.</p>
    <div class="modal-user-tag">
      <div class="mut-av"><?= strtoupper(substr($membre['prenom'],0,1).substr($membre['nom'],0,1)) ?></div>
      <?= htmlspecialchars($membre['prenom'].' '.$membre['nom']) ?>
    </div>
    <div class="modal-btns">
      <button class="btn-cancel-m" id="cancelLogout"><i class="fas fa-xmark"></i> Annuler</button>
      <a href="logout.php" class="btn-confirm-logout" id="confirmLogout">
        <span class="btn-ltxt"><i class="fas fa-right-from-bracket"></i> Déconnecter</span>
        <span class="btn-spin"></span>
      </a>
    </div>
  </div>
</div>

<!-- ══ OVERLAY MOBILE ══════════════════════════════════════ -->
<div class="sidebar-overlay" id="overlay" onclick="toggleSidebar()"></div>

<div class="layout">

  <!-- ══ SIDEBAR ════════════════════════════════════════════ -->
  <aside class="sidebar" id="sidebar">
    <div class="sidebar-logo">
      <div class="logo-icon"><i class="fas fa-coins"></i></div>
      <div>
        <div class="logo-text">TontineManager</div>
        <div class="logo-sub">Espace membre</div>
      </div>
    </div>

    <div class="sidebar-user">
      <div class="user-avatar">
        <?= strtoupper(substr($membre['prenom'],0,1).substr($membre['nom'],0,1)) ?>
      </div>
      <div>
        <div class="user-name"><?= htmlspecialchars($membre['prenom']) ?> <?= htmlspecialchars($membre['nom']) ?></div>
        <div class="user-role"><i class="fas fa-circle" style="font-size:.45rem;color:#10b981"></i> Membre actif</div>
      </div>
    </div>

    <nav class="sidebar-nav">
      <div class="nav-section">Menu</div>
      <button class="nav-item active" onclick="showSection('accueil', this)">
        <i class="fas fa-home"></i> Tableau de bord
      </button>
      <button class="nav-item" onclick="showSection('versement', this)">
        <i class="fas fa-paper-plane"></i> Effectuer un versement
      </button>
      <button class="nav-item" onclick="showSection('historique', this)">
        <i class="fas fa-history"></i> Historique
      </button>
      <button class="nav-item" onclick="showSection('tontines', this)">
        <i class="fas fa-piggy-bank"></i> Mes tontines
      </button>
      <div class="nav-section" style="margin-top:.75rem">Compte</div>
      <button class="nav-item" id="navNotif" onclick="showSection('notifications', this)">
        <i class="fas fa-bell"></i> Notifications
        <?php if ($notifsNonLues > 0): ?>
        <span class="nav-badge"><?= $notifsNonLues ?></span>
        <?php endif; ?>
      </button>
      <button class="nav-item" onclick="showSection('profil', this)">
        <i class="fas fa-user-circle"></i> Mon profil
      </button>
    </nav>

    <div class="sidebar-bottom">
      <button class="btn-logout" onclick="openLogoutModal()">
        <i class="fas fa-right-from-bracket"></i> Déconnexion
      </button>
    </div>
  </aside>

  <!-- ══ MAIN ════════════════════════════════════════════════ -->
  <div class="main">
    <header class="topbar">
      <div style="display:flex;align-items:center;gap:1rem">
        <button class="menu-toggle" onclick="toggleSidebar()"><i class="fas fa-bars"></i></button>
        <div>
          <div class="topbar-title" id="topbarTitle">Tableau de bord</div>
          <div class="topbar-sub"><?= date('l d M Y') ?></div>
        </div>
      </div>
      <div class="topbar-actions">
        <button class="notif-btn" onclick="showSection('notifications', document.getElementById('navNotif'))" title="Notifications">
          <i class="fas fa-bell"></i>
          <?php if ($notifsNonLues > 0): ?>
          <span class="notif-dot"><?= $notifsNonLues ?></span>
          <?php endif; ?>
        </button>
        <button class="btn-verser" onclick="showSection('versement', null)">
          <i class="fas fa-plus"></i> Verser
        </button>
      </div>
    </header>

    <div class="page-body">
      <?php if ($flash): ?>
      <div id="php-flash" data-type="<?= $flash['type'] ?>" data-text="<?= htmlspecialchars($flash['text']) ?>"></div>
      <?php endif; ?>

      <!-- ══ SECTION ACCUEIL ══════════════════════════════════ -->
      <div class="section active" id="sec-accueil">
        <div class="welcome-banner">
          <div class="wb-text">
            <div class="wb-hello">Bonjour 👋</div>
            <div class="wb-name"><?= htmlspecialchars($membre['prenom']) ?> <?= htmlspecialchars($membre['nom']) ?></div>
            <div class="wb-desc">Voici un aperçu de votre activité sur les tontines.</div>
          </div>
          <div class="wb-action">
            <button class="wb-cta" onclick="showSection('versement', null)">
              <i class="fas fa-paper-plane"></i> Faire un versement
            </button>
          </div>
        </div>

        <?php if ((int)$statsRes['nb_en_attente'] > 0): ?>
        <div class="pending-alert">
          <div class="pa-icon"><i class="fas fa-hourglass-half"></i></div>
          <div>
            <div class="pa-title">
              <?= (int)$statsRes['nb_en_attente'] ?> versement<?= (int)$statsRes['nb_en_attente'] > 1 ? 's' : '' ?> en attente de validation
            </div>
            <div class="pa-sub">L'administrateur va vérifier et valider vos paiements sous peu.</div>
          </div>
        </div>
        <?php endif; ?>

        <div class="stats-row">
          <div class="stat-tile">
            <div class="st-icon blue"><i class="fas fa-arrow-up"></i></div>
            <div><div class="st-val" data-count="<?= (int)$statsRes['total_verse'] ?>" data-suffix=" F">0</div><div class="st-lbl">Total validé (FCFA)</div></div>
          </div>
          <div class="stat-tile">
            <div class="st-icon green"><i class="fas fa-arrow-down"></i></div>
            <div><div class="st-val" data-count="<?= (int)$totalRecu ?>" data-suffix=" F">0</div><div class="st-lbl">Total reçu (FCFA)</div></div>
          </div>
          <div class="stat-tile">
            <div class="st-icon gold"><i class="fas fa-check-circle"></i></div>
            <div><div class="st-val" data-count="<?= (int)$statsRes['nb_paiements'] ?>">0</div><div class="st-lbl">Paiements validés</div></div>
          </div>
          <div class="stat-tile">
            <div class="st-icon orange"><i class="fas fa-hourglass-half"></i></div>
            <div><div class="st-val" data-count="<?= (int)$statsRes['nb_en_attente'] ?>">0</div><div class="st-lbl">En attente</div></div>
          </div>
          <div class="stat-tile">
            <div class="st-icon red"><i class="fas fa-exclamation-circle"></i></div>
            <div><div class="st-val" data-count="<?= (int)$statsRes['nb_retards'] ?>">0</div><div class="st-lbl">Paiements en retard</div></div>
          </div>
        </div>

        <?php if ($prochainTour): ?>
        <div class="next-tour-card">
          <div class="nt-icon"><i class="fas fa-trophy"></i></div>
          <div>
            <div class="nt-title">🎉 Votre prochain tour approche !</div>
            <div class="nt-sub"><?= htmlspecialchars($prochainTour['tontine_nom']) ?></div>
          </div>
          <div class="nt-date">
            <i class="fas fa-calendar-alt" style="opacity:.6;margin-right:.3rem"></i>
            <?= $prochainTour['date_prevue'] ? date('d/m/Y', strtotime($prochainTour['date_prevue'])) : 'À définir' ?>
          </div>
        </div>
        <?php endif; ?>

        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-history" style="color:var(--accent)"></i>
            Activité récente
            <a href="#" onclick="showSection('historique', null); return false;"
               style="margin-left:auto;font-size:.75rem;color:var(--accent);font-weight:500;text-decoration:none">
              Voir tout →
            </a>
          </div>
          <div class="cb-body" style="padding:.4rem 1.4rem">
            <ul class="cotis-list">
            <?php
            $mesCotisations->data_seek(0); $count = 0;
            while (($c = $mesCotisations->fetch_assoc()) && $count < 5): $count++;
              $icone = $c['statut'] === 'payee' ? 'check' : ($c['statut'] === 'retard' ? 'clock' : 'hourglass-half');
            ?>
              <li class="cotis-item" style="animation-delay:<?= $count*.06 ?>s">
                <div class="ci-icon <?= $c['statut'] ?>"><i class="fas fa-<?= $icone ?>"></i></div>
                <div>
                  <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                  <div class="ci-date"><?= date('d M Y', strtotime($c['date_paiement'])) ?></div>
                </div>
                <span class="ci-badge <?= $c['statut'] ?>">
                  <?= $c['statut'] === 'payee' ? 'Validé' : ($c['statut'] === 'retard' ? 'Retard' : 'En attente') ?>
                </span>
                <span class="ci-montant"><?= number_format($c['montant'],0,',',' ') ?> F</span>
              </li>
            <?php endwhile; ?>
            <?php if ($count === 0): ?>
              <li style="text-align:center;padding:2rem;color:var(--muted);font-size:.88rem">
                <i class="fas fa-inbox" style="font-size:1.5rem;display:block;margin-bottom:.5rem;opacity:.4"></i>
                Aucune cotisation pour l'instant
              </li>
            <?php endif; ?>
            </ul>
          </div>
        </div>
      </div>

      <!-- ══ SECTION VERSEMENT ════════════════════════════════ -->
      <div class="section" id="sec-versement">

        <!-- Bannière info workflow -->
        <div style="background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:var(--radius);padding:1rem 1.4rem;display:flex;align-items:center;gap:.85rem;margin-bottom:1.25rem">
          <div style="width:38px;height:38px;border-radius:10px;background:rgba(59,130,246,.15);color:#1d4ed8;display:grid;place-items:center;font-size:1rem;flex-shrink:0">
            <i class="fas fa-info-circle"></i>
          </div>
          <div>
            <div style="font-weight:700;font-size:.87rem;color:#1e40af">Comment ça fonctionne ?</div>
            <div style="font-size:.78rem;color:#2563eb;margin-top:.2rem;line-height:1.5">
              Soumettez votre versement → L'administrateur reçoit une notification → Il valide ou rejette → Vous êtes notifié du résultat.
            </div>
          </div>
        </div>

        <div class="verser-layout">
          <div class="card-box">
            <div class="cb-header"><i class="fas fa-paper-plane" style="color:var(--accent)"></i> Effectuer un versement</div>
            <div class="cb-body">
              <form method="POST" id="versementForm" enctype="multipart/form-data" onsubmit="return validateVersement()">
                <input type="hidden" name="action" value="verser">

                <!-- Tontine -->
                <div class="v-field">
                  <label class="v-label">Choisir la tontine *</label>
                  <select name="tontine_id" id="tontineSelect" class="v-select" required onchange="updateRecap()">
                    <option value="">— Sélectionner une tontine —</option>
                    <?php $tontinesActives->data_seek(0); while ($t = $tontinesActives->fetch_assoc()): ?>
                    <option value="<?= $t['id'] ?>" data-montant="<?= $t['montant_cotisation'] ?>">
                      <?= htmlspecialchars($t['nom']) ?> (<?= number_format($t['montant_cotisation'],0,',',' ') ?> FCFA)
                    </option>
                    <?php endwhile; ?>
                  </select>
                  <div class="v-hint"><i class="fas fa-info-circle"></i> Seules les tontines actives sont affichées.</div>
                </div>

                <!-- Montant -->
                <div class="v-field">
                  <label class="v-label">Montant (FCFA) *</label>
                  <div class="v-amount-wrap">
                    <input type="number" name="montant" id="montantInput" class="v-input"
                           placeholder="0" min="100" step="50" required oninput="updateRecap()">
                    <span class="v-currency">FCFA</span>
                  </div>
                  <div class="v-hint" id="montantHint"></div>
                </div>

                <!-- Type de paiement -->
                <div class="v-field">
                  <label class="v-label">Mode de paiement *</label>
                  <select name="type_paiement" id="typePaiementSelect" class="v-select" required onchange="onTypeChange()">
                    <option value="">— Choisir le mode —</option>
                    <option value="especes">💵 Espèces</option>
                    <option value="orange_money">🟠 Orange Money</option>
                    <option value="mtn_money">🟡 MTN Mobile Money</option>
                    <option value="virement">🏦 Virement bancaire</option>
                  </select>
                </div>

                <!-- Référence transaction -->
                <div class="v-field" id="refBlock" style="display:none">
                  <label class="v-label" id="refLabel">Numéro de transaction *</label>
                  <input type="text" name="reference" id="referenceInput" class="v-input" placeholder="Ex: MP230512XXXXXX">
                  <div class="v-hint" id="refHint"></div>
                </div>

                <!-- Upload preuve -->
                <div class="v-field" id="preuveBlock" style="display:none">
                  <label class="v-label">Capture / Reçu de paiement *</label>
                  <div id="dropZone"
                       onclick="document.getElementById('preuveInput').click()"
                       ondragover="event.preventDefault();this.classList.add('dz-over')"
                       ondragleave="this.classList.remove('dz-over')"
                       ondrop="handleDrop(event)"
                       style="border:2px dashed var(--border);border-radius:10px;padding:2rem 1rem;text-align:center;cursor:pointer;transition:all .2s;background:var(--bg)">
                    <i class="fas fa-cloud-upload-alt" style="font-size:1.8rem;color:var(--muted);display:block;margin-bottom:.5rem"></i>
                    <div style="font-size:.85rem;font-weight:600;color:var(--text)">Cliquez ou glissez votre fichier ici</div>
                    <div style="font-size:.75rem;color:var(--muted);margin-top:.25rem">JPG, PNG ou PDF — 5 Mo max</div>
                  </div>
                  <input type="file" name="preuve" id="preuveInput" accept=".jpg,.jpeg,.png,.pdf"
                         style="display:none" onchange="previewFile(this)">
                  <div id="previewWrap" style="display:none;margin-top:.85rem">
                    <div style="display:flex;align-items:center;gap:.75rem;background:#fff;border:1.5px solid var(--border);border-radius:10px;padding:.75rem 1rem">
                      <div id="previewThumbWrap">
                        <img id="previewImg" src="" alt="aperçu" style="width:52px;height:52px;object-fit:cover;border-radius:7px;display:none">
                        <div id="previewPdfIcon" style="width:52px;height:52px;border-radius:7px;background:var(--red-dim);color:var(--red);display:none;place-items:center;font-size:1.4rem">
                          <i class="fas fa-file-pdf"></i>
                        </div>
                      </div>
                      <div style="flex:1;min-width:0">
                        <div id="previewName" style="font-weight:600;font-size:.85rem;color:var(--text);white-space:nowrap;overflow:hidden;text-overflow:ellipsis"></div>
                        <div id="previewSize" style="font-size:.73rem;color:var(--muted);margin-top:.15rem"></div>
                      </div>
                      <button type="button" onclick="clearFile()" title="Supprimer"
                              style="width:30px;height:30px;border-radius:50%;border:1.5px solid var(--border);background:#fff;color:var(--muted);cursor:pointer;display:grid;place-items:center;font-size:.8rem;flex-shrink:0;transition:all .2s"
                              onmouseover="this.style.borderColor='var(--red)';this.style.color='var(--red)'"
                              onmouseout="this.style.borderColor='var(--border)';this.style.color='var(--muted)'">
                        <i class="fas fa-times"></i>
                      </button>
                    </div>
                  </div>
                  <div class="v-hint" id="preuveHint"></div>
                </div>

                <!-- Infos virement -->
                <div id="compteTresorierBlock" style="display:none;background:linear-gradient(135deg,#eff6ff,#dbeafe);border:1px solid #bfdbfe;border-radius:10px;padding:1rem 1.2rem;margin-bottom:1.2rem">
                  <div style="font-weight:700;font-size:.85rem;color:#1e40af;margin-bottom:.6rem">
                    <i class="fas fa-university" style="margin-right:.4rem"></i> Coordonnées bancaires du trésorier
                  </div>
                  <div style="font-size:.82rem;color:#1d4ed8;line-height:1.8">
                    <strong>Banque :</strong> Afriland First Bank<br>
                    <strong>Titulaire :</strong> Association TontineManager<br>
                    <strong>N° compte :</strong> 10001 — 00123456789 — 47<br>
                    <strong>Objet :</strong> Cotisation tontine — <em id="nomTontineVirement">…</em>
                  </div>
                </div>

                <!-- Note -->
                <div class="v-field">
                  <label class="v-label">Note / Référence (optionnel)</label>
                  <input type="text" name="note" class="v-input" placeholder="Ex: Cotisation mois de mai…">
                </div>

                <!-- Récapitulatif -->
                <div class="recap-box" id="recapBox" style="display:none">
                  <div class="recap-line"><span class="rl-lbl">Tontine</span><span class="rl-val" id="recapTontine">—</span></div>
                  <div class="recap-line"><span class="rl-lbl">Mode</span><span class="rl-val" id="recapMode">—</span></div>
                  <div class="recap-line"><span class="rl-lbl">Date</span><span class="rl-val"><?= date('d/m/Y') ?></span></div>
                  <div class="recap-line total"><span class="rl-lbl">Montant</span><span class="rl-val" id="recapMontant">0 FCFA</span></div>
                </div>

                <button type="submit" class="btn-submit-verser">
                  <i class="fas fa-paper-plane"></i> Soumettre le versement
                </button>
              </form>
            </div>
          </div>

          <div class="card-box">
            <div class="cb-header"><i class="fas fa-receipt" style="color:var(--green)"></i> Mes derniers versements</div>
            <div class="cb-body" style="padding:.2rem 1rem">
              <ul class="cotis-list">
              <?php $mesCotisations->data_seek(0); $i2=0; while ($c = $mesCotisations->fetch_assoc()): 
                $icone = $c['statut'] === 'payee' ? 'check' : ($c['statut'] === 'retard' ? 'clock' : 'hourglass-half');
              ?>
                <li class="cotis-item" style="animation-delay:<?= $i2++*.055 ?>s">
                  <div class="ci-icon <?= $c['statut'] ?>"><i class="fas fa-<?= $icone ?>"></i></div>
                  <div>
                    <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                    <div class="ci-date"><?= date('d M Y', strtotime($c['date_paiement'])) ?></div>
                  </div>
                  <div style="text-align:right">
                    <span class="ci-badge <?= $c['statut'] ?>">
                      <?= $c['statut'] === 'payee' ? 'Validé' : ($c['statut'] === 'retard' ? 'Retard' : 'En attente') ?>
                    </span><br>
                    <span class="ci-montant" style="margin-left:0"><?= number_format($c['montant'],0,',',' ') ?> F</span>
                  </div>
                </li>
              <?php endwhile; ?>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- ══ SECTION HISTORIQUE ═══════════════════════════════ -->
      <div class="section" id="sec-historique">
        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-history" style="color:var(--accent)"></i>
            Historique complet
            <span style="margin-left:auto;background:var(--accent-dim);color:var(--accent);border-radius:50px;padding:.2rem .65rem;font-size:.72rem;font-weight:700">
              <?= (int)$statsRes['nb_paiements'] + (int)$statsRes['nb_en_attente'] + (int)$statsRes['nb_retards'] ?> entrées
            </span>
          </div>
          <div class="cb-body" style="padding:.4rem 1.4rem">
            <div style="display:flex;gap:.5rem;margin-bottom:1rem;flex-wrap:wrap">
              <button class="filter-btn active" onclick="filterCotis('all', this)">Tous</button>
              <button class="filter-btn" onclick="filterCotis('payee', this)">✅ Validés</button>
              <button class="filter-btn" onclick="filterCotis('en_attente', this)">⏳ En attente</button>
              <button class="filter-btn" onclick="filterCotis('retard', this)">⚠ Retards</button>
            </div>
            <ul class="cotis-list" id="histList">
            <?php $mesCotisations->data_seek(0); $ih=0; while ($c = $mesCotisations->fetch_assoc()):
              $icone = $c['statut'] === 'payee' ? 'check-circle' : ($c['statut'] === 'retard' ? 'exclamation-circle' : 'hourglass-half');
              $labelStatut = $c['statut'] === 'payee' ? 'Validé' : ($c['statut'] === 'retard' ? 'Retard' : 'En attente');
            ?>
              <li class="cotis-item" data-statut="<?= $c['statut'] ?>" style="animation-delay:<?= $ih++*.055 ?>s">
                <div class="ci-icon <?= $c['statut'] ?>"><i class="fas fa-<?= $icone ?>"></i></div>
                <div style="flex:1">
                  <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                  <div class="ci-date"><?= date('d M Y à H:i', strtotime($c['date_paiement'])) ?></div>
                </div>
                <span class="ci-badge <?= $c['statut'] ?>"><?= $labelStatut ?></span>
                <span class="ci-montant" style="margin-left:.75rem"><?= number_format($c['montant'],0,',',' ') ?> F</span>
              </li>
            <?php endwhile; ?>
            </ul>
          </div>
        </div>
      </div>

      <!-- ══ SECTION TONTINES ═════════════════════════════════ -->
      <div class="section" id="sec-tontines">
        <?php if (empty($tontines)): ?>
        <div class="card-box">
          <div style="text-align:center;padding:4rem 1rem;color:var(--muted)">
            <i class="fas fa-piggy-bank" style="font-size:2.5rem;opacity:.25;display:block;margin-bottom:.75rem"></i>
            <p>Vous n'êtes inscrit à aucune tontine active pour le moment.</p>
            <p style="font-size:.82rem;margin-top:.4rem">Contactez l'administrateur pour rejoindre une tontine.</p>
          </div>
        </div>
        <?php else: ?>
        <div class="tontines-grid">
        <?php foreach ($tontines as $i => $t):
          $pct = $t['montant_cotisation'] > 0 ? min(100, round(($t['total_verse'] / ($t['montant_cotisation'] * 12)) * 100)) : 0;
        ?>
          <div class="tontine-card" style="animation-delay:<?= $i*.08 ?>s">
            <div class="tc-header">
              <div class="tc-icon"><i class="fas fa-coins"></i></div>
              <div><div class="tc-name"><?= htmlspecialchars($t['nom']) ?></div><div class="tc-freq"><?= ucfirst($t['frequence'] ?? 'mensuelle') ?></div></div>
            </div>
            <div class="tc-body">
              <div class="tc-stat-row"><span class="tc-stat-lbl">Cotisation</span><span class="tc-stat-val"><?= number_format($t['montant_cotisation'],0,',',' ') ?> FCFA</span></div>
              <div class="tc-stat-row"><span class="tc-stat-lbl">Total versé</span><span class="tc-stat-val" style="color:var(--accent)"><?= number_format($t['total_verse'],0,',',' ') ?> FCFA</span></div>
              <div class="tc-stat-row"><span class="tc-stat-lbl">Paiements</span><span class="tc-stat-val"><?= $t['nb_cotisations'] ?> fois</span></div>
              <div class="tc-progress-wrap">
                <div style="display:flex;justify-content:space-between;margin-bottom:.35rem">
                  <span class="tc-stat-lbl">Progression annuelle</span><span class="tc-stat-lbl"><?= $pct ?>%</span>
                </div>
                <div class="tc-progress-bar"><div class="tc-progress-fill" style="width:<?= $pct ?>%"></div></div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- ══ SECTION NOTIFICATIONS ════════════════════════════ -->
      <div class="section" id="sec-notifications">
        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-bell" style="color:var(--gold)"></i>
            Notifications
            <?php if ($notifsNonLues > 0): ?>
            <span style="background:var(--red);color:#fff;border-radius:50px;padding:.1rem .5rem;font-size:.7rem;font-weight:700;margin-left:.4rem">
              <?= $notifsNonLues ?> non lue(s)
            </span>
            <a href="?mark_read=1" class="mark-all-btn" style="margin-left:auto">
              <i class="fas fa-check-double"></i> Tout marquer comme lu
            </a>
            <?php endif; ?>
          </div>
          <div class="cb-body" style="padding:0">
            <ul class="notif-list">
            <?php
            $notifCount = 0;
            while ($n = $notifications->fetch_assoc()):
              $notifCount++;
              $icons = ['success'=>'check-circle','info'=>'info-circle','warning'=>'exclamation-triangle','danger'=>'times-circle'];
              $icon  = $icons[$n['type']] ?? 'bell';
            ?>
              <li class="notif-item <?= $n['lu'] ? '' : 'unread' ?>" style="animation-delay:<?= $notifCount*.06 ?>s">
                <div class="ni-dot <?= $n['lu'] ? 'read' : '' ?>"></div>
                <div class="ni-icon <?= $n['type'] ?>"><i class="fas fa-<?= $icon ?>"></i></div>
                <div>
                  <div class="ni-title"><?= htmlspecialchars($n['titre']) ?></div>
                  <div class="ni-msg"><?= htmlspecialchars($n['message']) ?></div>
                  <div class="ni-time"><i class="fas fa-clock" style="opacity:.5;margin-right:.25rem"></i><?= date('d M Y à H:i', strtotime($n['created_at'])) ?></div>
                </div>
              </li>
            <?php endwhile; ?>
            <?php if ($notifCount === 0): ?>
              <li style="text-align:center;padding:3.5rem 1rem;color:var(--muted)">
                <i class="fas fa-bell-slash" style="font-size:2rem;opacity:.25;display:block;margin-bottom:.75rem"></i>
                <p>Aucune notification pour le moment</p>
              </li>
            <?php endif; ?>
            </ul>
          </div>
        </div>
      </div>

      <!-- ══ SECTION PROFIL ═══════════════════════════════════ -->
      <div class="section" id="sec-profil">
        <div style="max-width:520px">
          <div class="card-box">
            <div class="cb-header"><i class="fas fa-user-circle" style="color:var(--accent)"></i> Mon profil</div>
            <div class="cb-body">
              <div style="text-align:center;margin-bottom:1.5rem">
                <div style="width:80px;height:80px;border-radius:50%;background:linear-gradient(135deg,var(--accent),#7c3aed);display:grid;place-items:center;margin:0 auto .75rem;font-weight:800;font-size:1.75rem;color:#fff;box-shadow:0 8px 28px rgba(26,108,255,.3)">
                  <?= strtoupper(substr($membre['prenom'],0,1).substr($membre['nom'],0,1)) ?>
                </div>
                <div style="font-weight:700;font-size:1.1rem;color:var(--ink)"><?= htmlspecialchars($membre['prenom']) ?> <?= htmlspecialchars($membre['nom']) ?></div>
                <div style="color:var(--muted);font-size:.82rem;margin-top:.2rem">Membre depuis <?= date('M Y', strtotime($membre['date_inscription'])) ?></div>
              </div>
              <?php $infos = [
                ['fas fa-envelope','Email',$membre['email']],
                ['fas fa-phone','Téléphone',$membre['telephone'] ?: '—'],
                ['fas fa-id-badge','Identifiant','#'.$membre['id']],
                ['fas fa-circle','Statut',ucfirst($membre['statut'])],
              ]; foreach ($infos as [$ico,$lbl,$val]): ?>
              <div style="display:flex;align-items:center;gap:1rem;padding:.75rem 0;border-bottom:1px solid var(--border)">
                <div style="width:34px;height:34px;border-radius:8px;background:var(--accent-dim);color:var(--accent);display:grid;place-items:center;font-size:.82rem;flex-shrink:0">
                  <i class="<?= $ico ?>"></i>
                </div>
                <div>
                  <div style="font-size:.72rem;color:var(--muted);font-weight:700;text-transform:uppercase;letter-spacing:.06em"><?= $lbl ?></div>
                  <div style="font-weight:600;font-size:.9rem;color:var(--text);margin-top:.1rem"><?= htmlspecialchars($val) ?></div>
                </div>
              </div>
              <?php endforeach; ?>
              <div style="margin-top:1.25rem;text-align:center">
                <a href="changer_mot_de_passe.php"
                   style="display:inline-flex;align-items:center;gap:.4rem;padding:.55rem 1.2rem;border-radius:8px;background:var(--bg);border:1.5px solid var(--border);color:var(--text);font-size:.83rem;font-weight:600;text-decoration:none;transition:all var(--transition)"
                   onmouseover="this.style.borderColor='var(--accent)';this.style.color='var(--accent)'"
                   onmouseout="this.style.borderColor='var(--border)';this.style.color='var(--text)'">
                  <i class="fas fa-key"></i> Changer le mot de passe
                </a>
              </div>
            </div>
          </div>
        </div>
      </div>

    </div><!-- /.page-body -->
  </div><!-- /.main -->
</div><!-- /.layout -->

<div id="toast-container"></div>

<script>
/* ══ Sections ══════════════════════════════════════════════ */
const sectionTitles = {
  accueil:'Tableau de bord', versement:'Effectuer un versement',
  historique:'Historique', tontines:'Mes tontines',
  notifications:'Notifications', profil:'Mon profil',
};
function showSection(id, navEl) {
  document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
  const target = document.getElementById('sec-' + id);
  if (target) target.classList.add('active');
  document.getElementById('topbarTitle').textContent = sectionTitles[id] || id;
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  if (navEl) navEl.classList.add('active');
  if (window.innerWidth <= 768) toggleSidebar(false);
}

/* ══ Sidebar mobile ═════════════════════════════════════════ */
function toggleSidebar(forceClose) {
  const sb  = document.getElementById('sidebar');
  const ov  = document.getElementById('overlay');
  const open = forceClose === false ? false : !sb.classList.contains('open');
  sb.classList.toggle('open', open);
  ov.classList.toggle('show', open);
}

/* ══ Modal déconnexion ══════════════════════════════════════ */
const logoutModal = document.getElementById('logoutModal');
function openLogoutModal() {
  logoutModal.classList.add('show');
  document.body.style.overflow = 'hidden';
}
function closeLogoutModal() {
  logoutModal.classList.remove('show');
  document.body.style.overflow = '';
}
document.getElementById('cancelLogout').addEventListener('click', closeLogoutModal);
logoutModal.addEventListener('click', e => { if (e.target === logoutModal) closeLogoutModal(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeLogoutModal(); });
document.getElementById('confirmLogout').addEventListener('click', function() { this.classList.add('loading'); });

/* ══ Count-up ═══════════════════════════════════════════════ */
document.querySelectorAll('[data-count]').forEach(el => {
  const target = parseInt(el.dataset.count, 10);
  const suffix = el.dataset.suffix || '';
  if (target === 0) { el.textContent = '0' + suffix; return; }
  const dur = 1000, step = performance.now();
  const tick = now => {
    const p = Math.min((now - step) / dur, 1);
    const v = Math.round((1 - Math.pow(1 - p, 3)) * target);
    el.textContent = v.toLocaleString('fr-FR') + suffix;
    if (p < 1) requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
});

/* ══ Labels modes de paiement ═══════════════════════════════ */
const modeLabels = {
  especes:      '💵 Espèces',
  orange_money: '🟠 Orange Money',
  mtn_money:    '🟡 MTN Mobile Money',
  virement:     '🏦 Virement bancaire',
};
const refInfos = {
  orange_money: { label: 'N° de transaction Orange Money *', hint: 'Ex : MP230512XXXXXX (reçu SMS)' },
  mtn_money:    { label: 'N° de transaction MTN Money *',    hint: 'Ex : 2405XXXXXXXX (reçu SMS)' },
  virement:     { label: 'Référence du virement *',          hint: 'Numéro visible sur le reçu bancaire' },
};

/* ══ Changement de type de paiement ═════════════════════════ */
function onTypeChange() {
  const type      = document.getElementById('typePaiementSelect').value;
  const refBlock  = document.getElementById('refBlock');
  const preuveBlk = document.getElementById('preuveBlock');
  const cptBlk    = document.getElementById('compteTresorierBlock');
  const refInp    = document.getElementById('referenceInput');

  refBlock.style.display  = 'none';
  preuveBlk.style.display = 'none';
  cptBlk.style.display    = 'none';
  refInp.required         = false;
  clearFile();

  if (!type) { updateRecap(); return; }

  if (type !== 'especes') preuveBlk.style.display = 'block';

  if (refInfos[type]) {
    refBlock.style.display = 'block';
    refInp.required        = true;
    document.getElementById('refLabel').textContent = refInfos[type].label;
    document.getElementById('refHint').textContent  = refInfos[type].hint;
  }
  if (type === 'virement') {
    cptBlk.style.display = 'block';
    const sel = document.getElementById('tontineSelect');
    if (sel.value) {
      document.getElementById('nomTontineVirement').textContent =
        sel.options[sel.selectedIndex].text.split('(')[0].trim();
    }
  }
  updateRecap();
}

/* ══ Récapitulatif versement ════════════════════════════════ */
function updateRecap() {
  const sel     = document.getElementById('tontineSelect');
  const montant = parseFloat(document.getElementById('montantInput').value) || 0;
  const type    = document.getElementById('typePaiementSelect').value;
  const recap   = document.getElementById('recapBox');
  const hint    = document.getElementById('montantHint');

  if (sel.value && montant > 0 && type) {
    const opt       = sel.options[sel.selectedIndex];
    const suggested = parseFloat(opt.dataset.montant) || 0;
    document.getElementById('recapTontine').textContent = opt.text.split('(')[0].trim();
    document.getElementById('recapMontant').textContent = montant.toLocaleString('fr-FR') + ' FCFA';
    document.getElementById('recapMode').textContent    = modeLabels[type] || type;
    recap.style.display = 'block';
    hint.innerHTML = (suggested && montant < suggested)
      ? `<span style="color:var(--red)"><i class="fas fa-info-circle"></i> Cotisation suggérée : ${suggested.toLocaleString('fr-FR')} FCFA.</span>`
      : '';
    if (type === 'virement' && sel.value) {
      document.getElementById('nomTontineVirement').textContent = opt.text.split('(')[0].trim();
    }
  } else {
    recap.style.display = 'none';
    hint.innerHTML = '';
  }
}

/* ══ Validation formulaire ══════════════════════════════════ */
function validateVersement() {
  const sel  = document.getElementById('tontineSelect').value;
  const amt  = parseFloat(document.getElementById('montantInput').value);
  const type = document.getElementById('typePaiementSelect').value;
  const ref  = document.getElementById('referenceInput');
  const file = document.getElementById('preuveInput');

  if (!sel)              { showToast('Veuillez sélectionner une tontine.', 'error'); return false; }
  if (!amt || amt < 100) { showToast('Montant invalide (minimum 100 FCFA).', 'error'); return false; }
  if (!type)             { showToast('Veuillez choisir un mode de paiement.', 'error'); return false; }
  if (ref.required && !ref.value.trim()) {
    showToast('Veuillez saisir le numéro de transaction.', 'error');
    ref.focus(); return false;
  }
  if (type !== 'especes' && !file.files.length) {
    showToast('Veuillez joindre une preuve de paiement.', 'error'); return false;
  }
  return true;
}

/* ══ Filtre historique ══════════════════════════════════════ */
function filterCotis(statut, btn) {
  document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('#histList li').forEach(li => {
    li.style.display = (statut === 'all' || li.dataset.statut === statut) ? '' : 'none';
  });
}

/* ══ Upload & drag-drop ═════════════════════════════════════ */
function handleDrop(e) {
  e.preventDefault();
  document.getElementById('dropZone').classList.remove('dz-over');
  const dt = e.dataTransfer;
  if (dt.files.length) {
    const fi = document.getElementById('preuveInput');
    const transfer = new DataTransfer();
    transfer.items.add(dt.files[0]);
    fi.files = transfer.files;
    previewFile(fi);
  }
}

function previewFile(input) {
  const file = input.files[0];
  if (!file) return;
  const wrap   = document.getElementById('previewWrap');
  const img    = document.getElementById('previewImg');
  const pdfIco = document.getElementById('previewPdfIcon');
  const name   = document.getElementById('previewName');
  const sizeEl = document.getElementById('previewSize');
  const hint   = document.getElementById('preuveHint');
  const ext    = file.name.split('.').pop().toLowerCase();

  if (file.size > 5 * 1024 * 1024) {
    hint.innerHTML = '<span style="color:var(--red)"><i class="fas fa-exclamation-circle"></i> Fichier trop volumineux (5 Mo max).</span>';
    clearFile(); return;
  }
  if (!['jpg','jpeg','png','pdf'].includes(ext)) {
    hint.innerHTML = '<span style="color:var(--red)"><i class="fas fa-exclamation-circle"></i> Format non accepté (JPG, PNG, PDF).</span>';
    clearFile(); return;
  }
  hint.innerHTML = '<span style="color:var(--green)"><i class="fas fa-check-circle"></i> Fichier prêt à l\'envoi.</span>';
  name.textContent = file.name;
  sizeEl.textContent = (file.size / 1024).toFixed(1) + ' Ko';
  img.style.display    = 'none';
  pdfIco.style.display = 'none';

  if (ext === 'pdf') {
    pdfIco.style.display = 'grid';
  } else {
    const reader = new FileReader();
    reader.onload = e => { img.src = e.target.result; img.style.display = 'block'; };
    reader.readAsDataURL(file);
  }
  wrap.style.display = 'block';
  document.getElementById('dropZone').style.display = 'none';
}

function clearFile() {
  document.getElementById('preuveInput').value = '';
  document.getElementById('previewWrap').style.display = 'none';
  document.getElementById('dropZone').style.display = 'block';
  document.getElementById('preuveHint').innerHTML = '';
}

/* ══ Toast ══════════════════════════════════════════════════ */
function showToast(text, type = 'success') {
  const icons = { success: 'fas fa-check-circle', error: 'fas fa-times-circle' };
  const tc = document.getElementById('toast-container');
  const t  = document.createElement('div');
  t.className = `toast-msg ${type}`;
  t.innerHTML = `<i class="${icons[type]}" style="font-size:1rem;flex-shrink:0"></i><span>${text}</span>`;
  tc.appendChild(t);
  setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 320); }, 4500);
}

/* Flash PHP → toast */
const flash = document.getElementById('php-flash');
if (flash) {
  showToast(flash.dataset.text, flash.dataset.type === 'success' ? 'success' : 'error');
  flash.remove();
  if (flash.dataset.type === 'success') {
    setTimeout(() => showSection('historique', null), 500);
  }
}
</script>
</body>
</html>