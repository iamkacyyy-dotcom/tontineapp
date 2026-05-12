<?php
/**
 * dashboard_membre.php — Espace personnel du membre
 */

session_start();
require_once 'db.php';

// ── Sécurité : authentification ───────────────────────────
if (!isset($_SESSION['membre_id'])) {
    header('Location: login.php');
    exit;
}
// Les admins ont leur propre dashboard
if ($_SESSION['role'] === 'admin') {
    header('Location: index.php');
    exit;
}

$membreId = (int)$_SESSION['membre_id'];
$db       = getDB();

// ── Traitement : Effectuer un versement ───────────────────
$flash = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verser') {
    $tontineId = (int)($_POST['tontine_id'] ?? 0);
    $montant   = (float)($_POST['montant'] ?? 0);

    if ($tontineId > 0 && $montant > 0) {
        $stmt = $db->prepare(
            "INSERT INTO cotisations (membre_id, tontine_id, montant, date_paiement, statut)
             VALUES (?, ?, ?, NOW(), 'payee')"
        );
        $stmt->bind_param('iid', $membreId, $tontineId, $montant);
        if ($stmt->execute()) {
            // Créer une notification de confirmation
            $notifMsg = "Votre versement de " . number_format($montant, 0, ',', ' ') . " FCFA a été enregistré avec succès.";
            $db->query("INSERT INTO notifications (membre_id, titre, message, type)
                        VALUES ($membreId, 'Versement confirmé ✅', " . $db->real_escape_string($notifMsg) . "', 'success')");
            $flash = ['type' => 'success', 'text' => 'Versement de ' . number_format($montant, 0, ',', ' ') . ' FCFA enregistré !'];
        } else {
            $flash = ['type' => 'error', 'text' => 'Erreur lors de l\'enregistrement.'];
        }
    } else {
        $flash = ['type' => 'error', 'text' => 'Montant ou tontine invalide.'];
    }
}

// ── Marquer les notifications comme lues ─────────────────
if (isset($_GET['mark_read'])) {
    $db->query("UPDATE notifications SET lu=1 WHERE membre_id=$membreId AND lu=0");
    header('Location: dashboard_membre.php');
    exit;
}

// ── Données du membre ─────────────────────────────────────
$membre = $db->query(
    "SELECT * FROM membres WHERE id=$membreId LIMIT 1"
)->fetch_assoc();

// Tontines du membre
$tontinesRes = $db->query("
    SELECT t.id, t.nom, t.montant_cotisation, t.frequence, t.statut,
           COALESCE(SUM(c.montant), 0) as total_verse,
           COUNT(c.id) as nb_cotisations
    FROM tontines t
    JOIN cotisations c ON c.tontine_id = t.id AND c.membre_id = $membreId AND c.statut='payee'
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

// Toutes les tontines actives pour le formulaire de versement
$tontinesActives = $db->query("SELECT id, nom, montant_cotisation FROM tontines WHERE statut='active' ORDER BY nom");

// Dernières cotisations du membre
$mesCotisations = $db->query("
    SELECT c.montant, c.date_paiement, c.statut, t.nom as tontine_nom
    FROM cotisations c
    JOIN tontines t ON c.tontine_id = t.id
    WHERE c.membre_id = $membreId
    ORDER BY c.date_paiement DESC LIMIT 10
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
        COALESCE(SUM(CASE WHEN statut='payee' THEN montant END), 0) as total_verse,
        COUNT(CASE WHEN statut='payee' THEN 1 END) as nb_paiements,
        COUNT(CASE WHEN statut='retard' THEN 1 END) as nb_retards
    FROM cotisations WHERE membre_id = $membreId
")->fetch_assoc();

$totalRecu = $db->query("
    SELECT COALESCE(SUM(montant_recu),0) as n FROM tours
    WHERE membre_id=$membreId AND statut='effectue'
")->fetch_assoc()['n'];

// Notifications du membre
$notifsNonLues = (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE membre_id=$membreId AND lu=0")->fetch_assoc()['n'];
$notifications = $db->query("
    SELECT * FROM notifications WHERE membre_id=$membreId
    ORDER BY lu ASC, created_at DESC LIMIT 15
");

$pageTitle = 'Mon Espace';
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

/* ── Reset & Tokens ─────────────────────────────────────── */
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

/* ════════════════════════════════════════════════════════════
   LAYOUT
════════════════════════════════════════════════════════════ */
.layout { display: flex; min-height: 100vh; }

/* ── Sidebar ─────────────────────────────────────────────── */
.sidebar {
  width: var(--sidebar-w);
  background: var(--ink);
  display: flex;
  flex-direction: column;
  position: fixed;
  inset-block: 0;
  left: 0;
  z-index: 100;
  transition: transform var(--transition);
  overflow: hidden;
}

/* Fond décoratif sidebar */
.sidebar::before {
  content: '';
  position: absolute;
  width: 300px; height: 300px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(26,108,255,.15) 0%, transparent 65%);
  bottom: -80px; right: -100px;
  pointer-events: none;
}

.sidebar-logo {
  padding: 1.5rem 1.4rem;
  display: flex;
  align-items: center;
  gap: .75rem;
  border-bottom: 1px solid rgba(255,255,255,.07);
}
.logo-icon {
  width: 38px; height: 38px;
  background: linear-gradient(135deg, var(--gold), #f97316);
  border-radius: 10px;
  display: grid; place-items: center;
  font-size: 1rem; color: #fff;
  box-shadow: 0 4px 14px rgba(240,180,41,.3);
  flex-shrink: 0;
}
.logo-text {
  font-family: 'Fraunces', serif;
  font-weight: 700; font-size: 1rem;
  color: #fff; line-height: 1.2;
  letter-spacing: -.02em;
}
.logo-sub { font-size: .68rem; color: rgba(255,255,255,.4); font-family: 'Outfit', sans-serif; }

/* Avatar membre dans sidebar */
.sidebar-user {
  padding: 1.2rem 1.4rem;
  display: flex;
  align-items: center;
  gap: .75rem;
  border-bottom: 1px solid rgba(255,255,255,.07);
}
.user-avatar {
  width: 42px; height: 42px; border-radius: 50%;
  background: linear-gradient(135deg, var(--accent), #7c3aed);
  display: grid; place-items: center;
  font-family: 'Outfit', sans-serif;
  font-weight: 700; font-size: .88rem;
  color: #fff; flex-shrink: 0;
  border: 2px solid rgba(255,255,255,.15);
}
.user-name { font-weight: 600; font-size: .88rem; color: #fff; }
.user-role { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: .1rem; }

/* Navigation sidebar */
.sidebar-nav { flex: 1; padding: 1rem 0; overflow-y: auto; }
.nav-section { padding: .5rem 1.4rem .25rem; font-size: .65rem; font-weight: 700; letter-spacing: .12em; text-transform: uppercase; color: rgba(255,255,255,.25); }
.nav-item {
  display: flex; align-items: center; gap: .75rem;
  padding: .7rem 1.4rem;
  font-size: .87rem; font-weight: 500;
  color: rgba(255,255,255,.55);
  cursor: pointer;
  transition: all var(--transition);
  position: relative;
  text-decoration: none;
  border: none; background: none; width: 100%; text-align: left;
}
.nav-item:hover { color: #fff; background: rgba(255,255,255,.06); }
.nav-item.active {
  color: #fff;
  background: rgba(26,108,255,.25);
  border-right: 3px solid var(--accent);
}
.nav-item.active i { color: var(--accent); }
.nav-item i { width: 18px; text-align: center; font-size: .88rem; }
.nav-badge {
  margin-left: auto;
  background: var(--red);
  color: #fff;
  font-size: .65rem; font-weight: 700;
  padding: .1rem .4rem;
  border-radius: 50px;
  min-width: 18px; text-align: center;
}

.sidebar-bottom {
  padding: 1rem 1.4rem;
  border-top: 1px solid rgba(255,255,255,.07);
}
.btn-logout {
  display: flex; align-items: center; gap: .6rem;
  width: 100%; padding: .65rem 1rem;
  background: rgba(239,68,68,.12);
  color: #fca5a5;
  border: 1px solid rgba(239,68,68,.2);
  border-radius: 9px;
  font-family: 'Outfit', sans-serif;
  font-size: .85rem; font-weight: 500;
  cursor: pointer;
  transition: all var(--transition);
  text-decoration: none;
}
.btn-logout:hover { background: rgba(239,68,68,.2); color: #fff; }

/* ── Main content ─────────────────────────────────────────── */
.main {
  margin-left: var(--sidebar-w);
  flex: 1;
  display: flex;
  flex-direction: column;
  min-height: 100vh;
}

/* ── Topbar ──────────────────────────────────────────────── */
.topbar {
  background: var(--surface);
  border-bottom: 1px solid var(--border);
  padding: .9rem 1.75rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  position: sticky; top: 0; z-index: 50;
  box-shadow: 0 1px 8px rgba(7,12,22,.05);
}
.topbar-title {
  font-family: 'Fraunces', serif;
  font-size: 1.1rem; font-weight: 700;
  color: var(--ink); letter-spacing: -.02em;
}
.topbar-sub { font-size: .8rem; color: var(--muted); margin-top: .1rem; }
.topbar-actions { display: flex; align-items: center; gap: .75rem; }

.notif-btn {
  position: relative;
  width: 38px; height: 38px;
  border-radius: 10px;
  border: 1.5px solid var(--border);
  background: var(--surface);
  display: grid; place-items: center;
  cursor: pointer;
  color: var(--muted);
  font-size: .9rem;
  transition: all var(--transition);
}
.notif-btn:hover { border-color: var(--accent); color: var(--accent); background: var(--accent-dim); }
.notif-dot {
  position: absolute; top: -3px; right: -3px;
  width: 16px; height: 16px;
  background: var(--red);
  border: 2px solid #fff;
  border-radius: 50%;
  font-size: .58rem; font-weight: 700;
  color: #fff;
  display: grid; place-items: center;
}

.btn-verser {
  display: inline-flex; align-items: center; gap: .4rem;
  padding: .6rem 1.25rem;
  background: var(--accent);
  color: #fff;
  border: none; border-radius: 9px;
  font-family: 'Outfit', sans-serif;
  font-size: .85rem; font-weight: 600;
  cursor: pointer;
  transition: all var(--transition);
  box-shadow: 0 4px 14px rgba(26,108,255,.3);
}
.btn-verser:hover { background: #1455d8; transform: translateY(-1px); box-shadow: 0 6px 20px rgba(26,108,255,.4); }

/* ── Page body ───────────────────────────────────────────── */
.page-body { padding: 1.75rem; flex: 1; }

/* ── Sections (pour navigation SPA) ─────────────────────── */
.section { display: none; }
.section.active { display: block; animation: fadeSection .35s ease both; }
@keyframes fadeSection { from { opacity:0; transform:translateY(12px); } to { opacity:1; transform:none; } }

/* ════ SECTION ACCUEIL ═════════════════════════════════════ */
.welcome-banner {
  background: linear-gradient(135deg, var(--ink) 0%, #162240 100%);
  border-radius: var(--radius);
  padding: 1.75rem 2rem;
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 1rem;
  margin-bottom: 1.5rem;
  position: relative;
  overflow: hidden;
}
.welcome-banner::before {
  content: '';
  position: absolute;
  width: 250px; height: 250px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(26,108,255,.2), transparent 65%);
  right: -50px; top: -80px;
}
.welcome-banner::after {
  content: '';
  position: absolute;
  width: 150px; height: 150px;
  border-radius: 50%;
  background: radial-gradient(circle, rgba(240,180,41,.15), transparent 65%);
  right: 150px; bottom: -50px;
}
.wb-text { position: relative; z-index: 1; }
.wb-hello { font-size: .85rem; color: rgba(255,255,255,.5); margin-bottom: .3rem; }
.wb-name { font-family: 'Fraunces', serif; font-size: 1.6rem; font-weight: 700; color: #fff; letter-spacing: -.03em; }
.wb-desc { font-size: .85rem; color: rgba(255,255,255,.45); margin-top: .3rem; }
.wb-action { position: relative; z-index: 1; }
.wb-cta {
  display: inline-flex; align-items: center; gap: .5rem;
  padding: .7rem 1.4rem;
  background: var(--gold);
  color: var(--ink);
  border: none; border-radius: 9px;
  font-family: 'Outfit', sans-serif;
  font-weight: 700; font-size: .88rem;
  cursor: pointer;
  box-shadow: 0 4px 16px rgba(240,180,41,.4);
  transition: all var(--transition);
  white-space: nowrap;
}
.wb-cta:hover { transform: translateY(-2px); box-shadow: 0 8px 24px rgba(240,180,41,.5); }

/* ── Stats rapides ───────────────────────────────────────── */
.stats-row {
  display: grid;
  grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
  gap: 1rem;
  margin-bottom: 1.5rem;
}
.stat-tile {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  padding: 1.2rem;
  display: flex;
  align-items: center;
  gap: 1rem;
  transition: transform var(--transition), box-shadow var(--transition);
  animation: slideUp .4s ease both;
}
.stat-tile:hover { transform: translateY(-3px); box-shadow: var(--shadow-md); }
.stat-tile:nth-child(2) { animation-delay: .07s; }
.stat-tile:nth-child(3) { animation-delay: .14s; }
.stat-tile:nth-child(4) { animation-delay: .21s; }
.st-icon {
  width: 44px; height: 44px; border-radius: 11px;
  display: grid; place-items: center;
  font-size: 1.1rem; flex-shrink: 0;
}
.st-icon.blue  { background: var(--accent-dim); color: var(--accent); }
.st-icon.gold  { background: var(--gold-dim);   color: var(--gold); }
.st-icon.green { background: var(--green-dim);  color: var(--green); }
.st-icon.red   { background: var(--red-dim);    color: var(--red); }
.st-val { font-family: 'Outfit', sans-serif; font-weight: 700; font-size: 1.4rem; color: var(--ink); line-height: 1; }
.st-lbl { font-size: .75rem; color: var(--muted); margin-top: .2rem; }

/* ── Tour prochaine ──────────────────────────────────────── */
.next-tour-card {
  background: linear-gradient(135deg, #ecfdf5, #d1fae5);
  border: 1px solid #a7f3d0;
  border-radius: var(--radius);
  padding: 1.25rem 1.4rem;
  display: flex;
  align-items: center;
  gap: 1rem;
  margin-bottom: 1.5rem;
}
.nt-icon {
  width: 50px; height: 50px; border-radius: 12px;
  background: linear-gradient(135deg, #10b981, #059669);
  display: grid; place-items: center;
  color: #fff; font-size: 1.3rem;
  box-shadow: 0 4px 14px rgba(16,185,129,.35);
  flex-shrink: 0;
}
.nt-title { font-weight: 700; font-size: .95rem; color: #065f46; }
.nt-sub   { font-size: .8rem; color: #059669; margin-top: .2rem; }
.nt-date  {
  margin-left: auto;
  background: #fff;
  border: 1px solid #a7f3d0;
  border-radius: 8px;
  padding: .4rem .85rem;
  font-weight: 700; font-size: .88rem;
  color: #065f46;
  white-space: nowrap;
}

/* ── Tontines du membre ──────────────────────────────────── */
.tontines-grid {
  display: grid;
  grid-template-columns: repeat(auto-fill, minmax(260px, 1fr));
  gap: 1rem;
  margin-bottom: 1.5rem;
}
.tontine-card {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  transition: transform var(--transition), box-shadow var(--transition);
  animation: slideUp .4s ease both;
}
.tontine-card:hover { transform: translateY(-4px); box-shadow: var(--shadow-md); }
.tc-header {
  background: linear-gradient(135deg, var(--ink), #162240);
  padding: 1.1rem 1.25rem;
  display: flex; align-items: center; gap: .75rem;
}
.tc-icon {
  width: 36px; height: 36px; border-radius: 9px;
  background: rgba(240,180,41,.2); color: var(--gold);
  display: grid; place-items: center; font-size: .9rem;
}
.tc-name { font-weight: 700; font-size: .9rem; color: #fff; }
.tc-freq { font-size: .72rem; color: rgba(255,255,255,.4); margin-top: .1rem; }
.tc-body { padding: 1.1rem 1.25rem; }
.tc-stat-row { display: flex; justify-content: space-between; margin-bottom: .6rem; }
.tc-stat-lbl { font-size: .75rem; color: var(--muted); }
.tc-stat-val { font-weight: 600; font-size: .83rem; color: var(--text); }
.tc-progress-wrap { margin-top: .75rem; }
.tc-progress-bar {
  height: 6px; background: var(--bg2);
  border-radius: 3px; overflow: hidden;
}
.tc-progress-fill {
  height: 100%;
  background: linear-gradient(90deg, var(--accent), var(--green));
  border-radius: 3px;
  transition: width 1s ease;
}

/* ════ SECTION VERSEMENT ══════════════════════════════════ */
.verser-layout {
  display: grid;
  grid-template-columns: 1fr 360px;
  gap: 1.25rem;
  align-items: start;
}
@media (max-width: 900px) { .verser-layout { grid-template-columns: 1fr; } }

.card-box {
  background: var(--surface);
  border: 1px solid var(--border);
  border-radius: var(--radius);
  overflow: hidden;
  box-shadow: var(--shadow);
}
.cb-header {
  padding: 1rem 1.4rem;
  border-bottom: 1px solid var(--border);
  font-weight: 700; font-size: .9rem;
  display: flex; align-items: center; gap: .5rem;
}
.cb-header i { opacity: .7; }
.cb-body { padding: 1.4rem; }

/* Form versement */
.v-field { margin-bottom: 1.2rem; }
.v-label {
  display: block; font-size: .78rem; font-weight: 700;
  letter-spacing: .06em; text-transform: uppercase;
  color: var(--muted); margin-bottom: .5rem;
}
.v-input, .v-select {
  width: 100%;
  padding: .75rem 1rem;
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .93rem; color: var(--text);
  background: #fff; outline: none;
  transition: border-color var(--transition), box-shadow var(--transition);
}
.v-input:focus, .v-select:focus {
  border-color: var(--accent);
  box-shadow: 0 0 0 3px rgba(26,108,255,.11);
}
.v-amount-wrap { position: relative; }
.v-currency {
  position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
  font-weight: 700; font-size: .8rem; color: var(--muted);
}
.v-hint { font-size: .75rem; color: var(--muted); margin-top: .4rem; }
.btn-submit-verser {
  width: 100%; padding: .85rem;
  background: linear-gradient(135deg, var(--accent), #0050d8);
  color: #fff; border: none; border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .93rem; font-weight: 700;
  cursor: pointer;
  box-shadow: 0 4px 16px rgba(26,108,255,.3);
  transition: all var(--transition);
  display: flex; align-items: center; justify-content: center; gap: .5rem;
}
.btn-submit-verser:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(26,108,255,.45); }

/* Récapitulatif versement */
.recap-box {
  background: var(--bg);
  border: 1px solid var(--border);
  border-radius: 10px;
  padding: 1rem 1.1rem;
  margin-bottom: 1.4rem;
}
.recap-line { display: flex; justify-content: space-between; align-items: center; margin-bottom: .5rem; font-size: .85rem; }
.recap-line:last-child { margin: 0; padding-top: .5rem; border-top: 1px dashed var(--border); }
.recap-line .rl-lbl  { color: var(--muted); }
.recap-line .rl-val  { font-weight: 600; }
.recap-line.total .rl-val { color: var(--accent); font-size: 1rem; }

/* Historique cotisations */
.cotis-list { list-style: none; }
.cotis-item {
  display: flex; align-items: center; gap: .85rem;
  padding: .85rem 0;
  border-bottom: 1px solid var(--border);
  animation: slideUp .3s ease both;
}
.cotis-item:last-child { border-bottom: none; }
.ci-icon {
  width: 36px; height: 36px; border-radius: 9px;
  display: grid; place-items: center; font-size: .85rem; flex-shrink: 0;
}
.ci-icon.payee  { background: var(--green-dim); color: var(--green); }
.ci-icon.retard { background: var(--red-dim);   color: var(--red); }
.ci-tontine { font-size: .82rem; font-weight: 600; color: var(--text); }
.ci-date    { font-size: .73rem; color: var(--muted); margin-top: .1rem; }
.ci-montant {
  margin-left: auto;
  font-weight: 700; font-size: .88rem;
  color: var(--green);
  font-family: 'Outfit', sans-serif;
}
.ci-badge {
  padding: .18rem .55rem;
  border-radius: 50px; font-size: .68rem; font-weight: 700;
}
.ci-badge.payee  { background: var(--green-dim); color: #065f46; }
.ci-badge.retard { background: var(--red-dim);   color: #7f1d1d; }

/* ════ SECTION NOTIFICATIONS ═══════════════════════════════ */
.notif-list { list-style: none; }
.notif-item {
  display: flex; align-items: flex-start; gap: .85rem;
  padding: 1rem 1.1rem;
  border-bottom: 1px solid var(--border);
  transition: background var(--transition);
  animation: slideUp .35s ease both;
}
.notif-item:last-child { border-bottom: none; }
.notif-item.unread { background: linear-gradient(90deg, rgba(26,108,255,.04), transparent); }
.notif-item:hover  { background: #f5f8ff; }
.ni-dot {
  width: 8px; height: 8px; border-radius: 50%;
  background: var(--accent); flex-shrink: 0;
  margin-top: .45rem;
}
.ni-dot.read { background: var(--border); }
.ni-icon {
  width: 38px; height: 38px; border-radius: 10px;
  display: grid; place-items: center;
  font-size: .88rem; flex-shrink: 0;
}
.ni-icon.success { background: var(--green-dim); color: var(--green); }
.ni-icon.info    { background: var(--accent-dim); color: var(--accent); }
.ni-icon.warning { background: var(--gold-dim);   color: var(--gold); }
.ni-icon.danger  { background: var(--red-dim);    color: var(--red); }
.ni-title { font-weight: 700; font-size: .88rem; color: var(--text); }
.ni-msg   { font-size: .8rem; color: var(--muted); margin-top: .2rem; line-height: 1.5; }
.ni-time  { font-size: .72rem; color: var(--muted); margin-top: .35rem; }
.mark-all-btn {
  display: inline-flex; align-items: center; gap: .35rem;
  padding: .42rem .9rem;
  background: var(--accent-dim); color: var(--accent);
  border: 1px solid rgba(26,108,255,.25);
  border-radius: 7px; font-family: 'Outfit', sans-serif;
  font-size: .78rem; font-weight: 600; cursor: pointer;
  text-decoration: none; transition: all var(--transition);
}
.mark-all-btn:hover { background: var(--accent); color: #fff; }

/* ── Toast notification ──────────────────────────────────── */
#toast-container {
  position: fixed; bottom: 1.5rem; right: 1.5rem; z-index: 9999;
  display: flex; flex-direction: column; gap: .5rem;
}
.toast-msg {
  display: flex; align-items: center; gap: .75rem;
  padding: .85rem 1.25rem;
  background: var(--ink); color: #fff;
  border-radius: 12px; font-size: .88rem;
  box-shadow: var(--shadow-md);
  min-width: 280px;
  animation: toastIn .35s cubic-bezier(.34,1.56,.64,1) both;
}
.toast-msg.success { border-left: 4px solid var(--green); }
.toast-msg.error   { border-left: 4px solid var(--red); }
.toast-msg.out     { animation: toastOut .3s ease forwards; }

/* ── Mobile sidebar toggle ───────────────────────────────── */
.menu-toggle {
  display: none;
  width: 38px; height: 38px;
  border-radius: 9px; border: 1.5px solid var(--border);
  background: var(--surface); cursor: pointer;
  color: var(--text); font-size: .9rem;
  place-items: center;
}
.sidebar-overlay {
  display: none; position: fixed; inset: 0;
  background: rgba(7,12,22,.5); z-index: 99;
  backdrop-filter: blur(2px);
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
@media (max-width: 420px) {
  .stats-row { grid-template-columns: 1fr; }
}

/* ── Keyframes ───────────────────────────────────────────── */
@keyframes slideUp  { from { opacity:0; transform:translateY(14px); } to { opacity:1; transform:none; } }
@keyframes toastIn  { from { opacity:0; transform:translateX(30px) scale(.9); } to { opacity:1; transform:none; } }
@keyframes toastOut { to   { opacity:0; transform:translateX(30px); } }
</style>
</head>
<body>

<!-- ══ Overlay mobile ══════════════════════════════════════ -->
<div class="sidebar-overlay" id="overlay" onclick="toggleSidebar()"></div>

<div class="layout">

  <!-- ══════════════════════════════════════════════════════
       SIDEBAR
  ══════════════════════════════════════════════════════ -->
  <aside class="sidebar" id="sidebar">

    <!-- Logo -->
    <div class="sidebar-logo">
      <div class="logo-icon"><i class="fas fa-coins"></i></div>
      <div>
        <div class="logo-text">TontineManager</div>
        <div class="logo-sub">Espace membre</div>
      </div>
    </div>

    <!-- Info utilisateur -->
    <div class="sidebar-user">
      <div class="user-avatar">
        <?= strtoupper(substr($membre['prenom'],0,1).substr($membre['nom'],0,1)) ?>
      </div>
      <div>
        <div class="user-name"><?= htmlspecialchars($membre['prenom']) ?> <?= htmlspecialchars($membre['nom']) ?></div>
        <div class="user-role"><i class="fas fa-circle" style="font-size:.45rem;color:#10b981"></i> Membre actif</div>
      </div>
    </div>

    <!-- Navigation -->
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

    <!-- Déconnexion -->
    <div class="sidebar-bottom">
      <a href="logout.php" class="btn-logout">
        <i class="fas fa-right-from-bracket"></i> Déconnexion
      </a>
    </div>
  </aside>

  <!-- ══════════════════════════════════════════════════════
       MAIN
  ══════════════════════════════════════════════════════ -->
  <div class="main">

    <!-- Topbar -->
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

    <!-- Page body -->
    <div class="page-body">

      <!-- ══ PHP flash message ══════════════════════════════ -->
      <?php if ($flash): ?>
      <div id="php-flash" data-type="<?= $flash['type'] ?>" data-text="<?= htmlspecialchars($flash['text']) ?>"></div>
      <?php endif; ?>

      <!-- ══════════════════════════════════════════════════
           SECTION : ACCUEIL
      ══════════════════════════════════════════════════ -->
      <div class="section active" id="sec-accueil">

        <!-- Bannière de bienvenue -->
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

        <!-- Statistiques -->
        <div class="stats-row">
          <div class="stat-tile">
            <div class="st-icon blue"><i class="fas fa-arrow-up"></i></div>
            <div>
              <div class="st-val" data-count="<?= (int)$statsRes['total_verse'] ?>"
                   data-suffix=" F">0</div>
              <div class="st-lbl">Total versé (FCFA)</div>
            </div>
          </div>
          <div class="stat-tile">
            <div class="st-icon green"><i class="fas fa-arrow-down"></i></div>
            <div>
              <div class="st-val" data-count="<?= (int)$totalRecu ?>"
                   data-suffix=" F">0</div>
              <div class="st-lbl">Total reçu (FCFA)</div>
            </div>
          </div>
          <div class="stat-tile">
            <div class="st-icon gold"><i class="fas fa-check-circle"></i></div>
            <div>
              <div class="st-val" data-count="<?= (int)$statsRes['nb_paiements'] ?>">0</div>
              <div class="st-lbl">Paiements effectués</div>
            </div>
          </div>
          <div class="stat-tile">
            <div class="st-icon red"><i class="fas fa-exclamation-circle"></i></div>
            <div>
              <div class="st-val" data-count="<?= (int)$statsRes['nb_retards'] ?>">0</div>
              <div class="st-lbl">Paiements en retard</div>
            </div>
          </div>
        </div>

        <!-- Prochain tour -->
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

        <!-- Dernières cotisations (aperçu) -->
        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-history" style="color:var(--accent)"></i>
            Activité récente
            <a href="#" onclick="showSection('historique', null); return false;"
               style="margin-left:auto;font-size:.75rem;color:var(--accent);font-weight:500;text-decoration:none">
              Voir tout →
            </a>
          </div>
          <div class="cb-body" style="padding: .4rem 1.4rem">
            <ul class="cotis-list">
            <?php
            $mesCotisations->data_seek(0);
            $count = 0;
            while ($c = $mesCotisations->fetch_assoc() and $count < 5):
              $count++;
            ?>
              <li class="cotis-item" style="animation-delay:<?= $count * .06 ?>s">
                <div class="ci-icon <?= $c['statut'] ?>">
                  <i class="fas fa-<?= $c['statut'] === 'payee' ? 'check' : 'clock' ?>"></i>
                </div>
                <div>
                  <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                  <div class="ci-date"><?= date('d M Y', strtotime($c['date_paiement'])) ?></div>
                </div>
                <span class="ci-badge <?= $c['statut'] ?>"><?= ucfirst($c['statut']) ?></span>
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

      <!-- ══════════════════════════════════════════════════
           SECTION : VERSEMENT
      ══════════════════════════════════════════════════ -->
      <div class="section" id="sec-versement">
        <div class="verser-layout">

          <!-- Formulaire -->
          <div class="card-box">
            <div class="cb-header">
              <i class="fas fa-paper-plane" style="color:var(--accent)"></i>
              Effectuer un versement
            </div>
            <div class="cb-body">
              <form method="POST" id="versementForm" onsubmit="return validateVersement()">
                <input type="hidden" name="action" value="verser">

                <div class="v-field">
                  <label class="v-label">Choisir la tontine *</label>
                  <select name="tontine_id" id="tontineSelect" class="v-select" required
                          onchange="updateRecap()">
                    <option value="">— Sélectionner une tontine —</option>
                    <?php while ($t = $tontinesActives->fetch_assoc()): ?>
                    <option value="<?= $t['id'] ?>"
                            data-montant="<?= $t['montant_cotisation'] ?>">
                      <?= htmlspecialchars($t['nom']) ?>
                      (<?= number_format($t['montant_cotisation'],0,',',' ') ?> FCFA)
                    </option>
                    <?php endwhile; ?>
                  </select>
                  <div class="v-hint"><i class="fas fa-info-circle"></i> Seules les tontines actives sont affichées.</div>
                </div>

                <div class="v-field">
                  <label class="v-label">Montant (FCFA) *</label>
                  <div class="v-amount-wrap">
                    <input type="number" name="montant" id="montantInput" class="v-input"
                           placeholder="0" min="100" step="50"
                           required oninput="updateRecap()">
                    <span class="v-currency">FCFA</span>
                  </div>
                  <div class="v-hint" id="montantHint"></div>
                </div>

                <div class="v-field">
                  <label class="v-label">Note / Référence (optionnel)</label>
                  <input type="text" name="note" class="v-input" placeholder="Ex: Cotisation mois de mai…">
                </div>

                <!-- Récapitulatif -->
                <div class="recap-box" id="recapBox" style="display:none">
                  <div class="recap-line">
                    <span class="rl-lbl">Tontine</span>
                    <span class="rl-val" id="recapTontine">—</span>
                  </div>
                  <div class="recap-line">
                    <span class="rl-lbl">Date</span>
                    <span class="rl-val"><?= date('d/m/Y') ?></span>
                  </div>
                  <div class="recap-line total">
                    <span class="rl-lbl">Montant</span>
                    <span class="rl-val" id="recapMontant">0 FCFA</span>
                  </div>
                </div>

                <button type="submit" class="btn-submit-verser">
                  <i class="fas fa-paper-plane"></i> Confirmer le versement
                </button>
              </form>
            </div>
          </div>

          <!-- Historique latéral -->
          <div class="card-box">
            <div class="cb-header">
              <i class="fas fa-receipt" style="color:var(--green)"></i>
              Mes derniers versements
            </div>
            <div class="cb-body" style="padding:.2rem 1rem">
              <ul class="cotis-list">
              <?php
              $mesCotisations->data_seek(0);
              $i2 = 0;
              while ($c = $mesCotisations->fetch_assoc()):
              ?>
                <li class="cotis-item" style="animation-delay:<?= $i2++ * .055 ?>s">
                  <div class="ci-icon <?= $c['statut'] ?>">
                    <i class="fas fa-<?= $c['statut'] === 'payee' ? 'check' : 'clock' ?>"></i>
                  </div>
                  <div>
                    <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                    <div class="ci-date"><?= date('d M Y', strtotime($c['date_paiement'])) ?></div>
                  </div>
                  <span class="ci-montant"><?= number_format($c['montant'],0,',',' ') ?> F</span>
                </li>
              <?php endwhile; ?>
              </ul>
            </div>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════
           SECTION : HISTORIQUE COMPLET
      ══════════════════════════════════════════════════ -->
      <div class="section" id="sec-historique">
        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-history" style="color:var(--accent)"></i>
            Historique complet des cotisations
            <span style="margin-left:auto;background:var(--accent-dim);color:var(--accent);
                         border-radius:50px;padding:.2rem .65rem;font-size:.72rem;font-weight:700">
              <?= $statsRes['nb_paiements'] ?> paiements
            </span>
          </div>
          <div class="cb-body" style="padding:.4rem 1.4rem">
            <!-- Filtre rapide -->
            <div style="display:flex;gap:.5rem;margin-bottom:1rem;flex-wrap:wrap">
              <button class="filter-btn active" onclick="filterCotis('all', this)">Tous</button>
              <button class="filter-btn" onclick="filterCotis('payee', this)">✅ Payés</button>
              <button class="filter-btn" onclick="filterCotis('retard', this)">⚠ Retards</button>
            </div>
            <ul class="cotis-list" id="histList">
            <?php
            $mesCotisations->data_seek(0);
            $ih = 0;
            while ($c = $mesCotisations->fetch_assoc()):
            ?>
              <li class="cotis-item" data-statut="<?= $c['statut'] ?>"
                  style="animation-delay:<?= $ih++ * .055 ?>s">
                <div class="ci-icon <?= $c['statut'] ?>">
                  <i class="fas fa-<?= $c['statut'] === 'payee' ? 'check-circle' : 'exclamation-circle' ?>"></i>
                </div>
                <div style="flex:1">
                  <div class="ci-tontine"><?= htmlspecialchars($c['tontine_nom']) ?></div>
                  <div class="ci-date"><?= date('d M Y à H:i', strtotime($c['date_paiement'])) ?></div>
                </div>
                <span class="ci-badge <?= $c['statut'] ?>"><?= ucfirst($c['statut']) ?></span>
                <span class="ci-montant" style="margin-left:.75rem">
                  <?= number_format($c['montant'],0,',',' ') ?> F
                </span>
              </li>
            <?php endwhile; ?>
            </ul>
          </div>
        </div>
      </div>

      <!-- ══════════════════════════════════════════════════
           SECTION : MES TONTINES
      ══════════════════════════════════════════════════ -->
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
          $montantCot = $t['montant_cotisation'];
          $totalVerse = $t['total_verse'];
          $pct = $montantCot > 0 ? min(100, round(($totalVerse / ($montantCot * 12)) * 100)) : 0;
        ?>
          <div class="tontine-card" style="animation-delay:<?= $i * .08 ?>s">
            <div class="tc-header">
              <div class="tc-icon"><i class="fas fa-coins"></i></div>
              <div>
                <div class="tc-name"><?= htmlspecialchars($t['nom']) ?></div>
                <div class="tc-freq"><?= ucfirst($t['frequence'] ?? 'mensuelle') ?></div>
              </div>
            </div>
            <div class="tc-body">
              <div class="tc-stat-row">
                <span class="tc-stat-lbl">Cotisation</span>
                <span class="tc-stat-val"><?= number_format($t['montant_cotisation'],0,',',' ') ?> FCFA</span>
              </div>
              <div class="tc-stat-row">
                <span class="tc-stat-lbl">Total versé</span>
                <span class="tc-stat-val" style="color:var(--accent)"><?= number_format($t['total_verse'],0,',',' ') ?> FCFA</span>
              </div>
              <div class="tc-stat-row">
                <span class="tc-stat-lbl">Paiements</span>
                <span class="tc-stat-val"><?= $t['nb_cotisations'] ?> fois</span>
              </div>
              <div class="tc-progress-wrap">
                <div style="display:flex;justify-content:space-between;margin-bottom:.35rem">
                  <span class="tc-stat-lbl">Progression annuelle</span>
                  <span class="tc-stat-lbl"><?= $pct ?>%</span>
                </div>
                <div class="tc-progress-bar">
                  <div class="tc-progress-fill" style="width:<?= $pct ?>%"></div>
                </div>
              </div>
            </div>
          </div>
        <?php endforeach; ?>
        </div>
        <?php endif; ?>
      </div>

      <!-- ══════════════════════════════════════════════════
           SECTION : NOTIFICATIONS
      ══════════════════════════════════════════════════ -->
      <div class="section" id="sec-notifications">
        <div class="card-box">
          <div class="cb-header">
            <i class="fas fa-bell" style="color:var(--gold)"></i>
            Notifications
            <?php if ($notifsNonLues > 0): ?>
            <span style="background:var(--red);color:#fff;border-radius:50px;
                         padding:.1rem .5rem;font-size:.7rem;font-weight:700;margin-left:.4rem">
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
              $icon = $icons[$n['type']] ?? 'bell';
            ?>
              <li class="notif-item <?= $n['lu'] ? '' : 'unread' ?>"
                  style="animation-delay:<?= $notifCount * .06 ?>s">
                <div class="ni-dot <?= $n['lu'] ? 'read' : '' ?>"></div>
                <div class="ni-icon <?= $n['type'] ?>">
                  <i class="fas fa-<?= $icon ?>"></i>
                </div>
                <div>
                  <div class="ni-title"><?= htmlspecialchars($n['titre']) ?></div>
                  <div class="ni-msg"><?= htmlspecialchars($n['message']) ?></div>
                  <div class="ni-time">
                    <i class="fas fa-clock" style="opacity:.5;margin-right:.25rem"></i>
                    <?= date('d M Y à H:i', strtotime($n['created_at'])) ?>
                  </div>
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

      <!-- ══════════════════════════════════════════════════
           SECTION : PROFIL
      ══════════════════════════════════════════════════ -->
      <div class="section" id="sec-profil">
        <div style="max-width:520px">
          <div class="card-box">
            <div class="cb-header">
              <i class="fas fa-user-circle" style="color:var(--accent)"></i>
              Mon profil
            </div>
            <div class="cb-body">
              <!-- Avatar -->
              <div style="text-align:center;margin-bottom:1.5rem">
                <div style="width:80px;height:80px;border-radius:50%;
                     background:linear-gradient(135deg,var(--accent),#7c3aed);
                     display:grid;place-items:center;margin:0 auto .75rem;
                     font-family:'Outfit',sans-serif;font-weight:800;font-size:1.75rem;color:#fff;
                     box-shadow:0 8px 28px rgba(26,108,255,.3)">
                  <?= strtoupper(substr($membre['prenom'],0,1).substr($membre['nom'],0,1)) ?>
                </div>
                <div style="font-weight:700;font-size:1.1rem;color:var(--ink)">
                  <?= htmlspecialchars($membre['prenom']) ?> <?= htmlspecialchars($membre['nom']) ?>
                </div>
                <div style="color:var(--muted);font-size:.82rem;margin-top:.2rem">
                  Membre depuis <?= date('M Y', strtotime($membre['date_inscription'])) ?>
                </div>
              </div>

              <!-- Infos -->
              <?php $infos = [
                ['fas fa-envelope','Email',$membre['email']],
                ['fas fa-phone','Téléphone',$membre['telephone'] ?: '—'],
                ['fas fa-id-badge','Identifiant','#'.$membre['id']],
                ['fas fa-circle','Statut',ucfirst($membre['statut'])],
              ]; foreach ($infos as [$ico,$lbl,$val]): ?>
              <div style="display:flex;align-items:center;gap:1rem;padding:.75rem 0;border-bottom:1px solid var(--border)">
                <div style="width:34px;height:34px;border-radius:8px;background:var(--accent-dim);
                     color:var(--accent);display:grid;place-items:center;font-size:.82rem;flex-shrink:0">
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
                   style="display:inline-flex;align-items:center;gap:.4rem;
                          padding:.55rem 1.2rem;border-radius:8px;
                          background:var(--bg);border:1.5px solid var(--border);
                          color:var(--text);font-size:.83rem;font-weight:600;
                          text-decoration:none;transition:all var(--transition)"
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

<!-- Toast container -->
<div id="toast-container"></div>

<style>
/* Filter buttons pour historique */
.filter-btn {
  padding: .3rem .8rem;
  border-radius: 50px;
  border: 1.5px solid var(--border);
  background: var(--surface);
  font-family: 'Outfit', sans-serif;
  font-size: .78rem; font-weight: 600;
  color: var(--muted); cursor: pointer;
  transition: all var(--transition);
}
.filter-btn.active, .filter-btn:hover {
  border-color: var(--accent);
  background: var(--accent-dim);
  color: var(--accent);
}
</style>

<script>
/* ── Navigation entre sections ───────────────────────────── */
const sectionTitles = {
  accueil:       'Tableau de bord',
  versement:     'Effectuer un versement',
  historique:    'Historique',
  tontines:      'Mes tontines',
  notifications: 'Notifications',
  profil:        'Mon profil',
};

function showSection(id, navEl) {
  // Cacher toutes les sections
  document.querySelectorAll('.section').forEach(s => s.classList.remove('active'));
  // Afficher la section cible
  const target = document.getElementById('sec-' + id);
  if (target) target.classList.add('active');

  // Mettre à jour le titre de la topbar
  document.getElementById('topbarTitle').textContent = sectionTitles[id] || id;

  // Mettre à jour la nav active
  document.querySelectorAll('.nav-item').forEach(n => n.classList.remove('active'));
  if (navEl) navEl.classList.add('active');

  // Fermer la sidebar sur mobile
  if (window.innerWidth <= 768) toggleSidebar(false);
}

/* ── Sidebar mobile ──────────────────────────────────────── */
function toggleSidebar(forceClose) {
  const sb  = document.getElementById('sidebar');
  const ov  = document.getElementById('overlay');
  const open = forceClose === false ? false : !sb.classList.contains('open');
  sb.classList.toggle('open', open);
  ov.classList.toggle('show', open);
}

/* ── Count-up animé ──────────────────────────────────────── */
document.querySelectorAll('[data-count]').forEach(el => {
  const target = parseInt(el.dataset.count, 10);
  const suffix = el.dataset.suffix || '';
  if (target === 0) { el.textContent = '0' + suffix; return; }
  let start = 0;
  const dur = 1000, step = performance.now();
  const tick = now => {
    const p = Math.min((now - step) / dur, 1);
    const v = Math.round((1 - Math.pow(1 - p, 3)) * target);
    el.textContent = v.toLocaleString('fr-FR') + suffix;
    if (p < 1) requestAnimationFrame(tick);
  };
  requestAnimationFrame(tick);
});

/* ── Récapitulatif versement ─────────────────────────────── */
function updateRecap() {
  const sel     = document.getElementById('tontineSelect');
  const montant = parseFloat(document.getElementById('montantInput').value) || 0;
  const recap   = document.getElementById('recapBox');
  const hint    = document.getElementById('montantHint');

  if (sel.value && montant > 0) {
    const opt       = sel.options[sel.selectedIndex];
    const suggested = parseFloat(opt.dataset.montant) || 0;
    document.getElementById('recapTontine').textContent = opt.text.split('(')[0].trim();
    document.getElementById('recapMontant').textContent = montant.toLocaleString('fr-FR') + ' FCFA';
    recap.style.display = 'block';

    if (suggested && montant < suggested) {
      hint.innerHTML = `<span style="color:var(--red)"><i class="fas fa-info-circle"></i> La cotisation suggérée est de ${suggested.toLocaleString('fr-FR')} FCFA.</span>`;
    } else {
      hint.innerHTML = '';
    }
  } else {
    recap.style.display = 'none';
    hint.innerHTML = '';
  }
}

/* ── Validation versement ────────────────────────────────── */
function validateVersement() {
  const sel = document.getElementById('tontineSelect').value;
  const amt = parseFloat(document.getElementById('montantInput').value);
  if (!sel) { showToast('Veuillez sélectionner une tontine.', 'error'); return false; }
  if (!amt || amt < 100) { showToast('Montant invalide (minimum 100 FCFA).', 'error'); return false; }
  return true;
}

/* ── Filtre historique ───────────────────────────────────── */
function filterCotis(statut, btn) {
  document.querySelectorAll('.filter-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  document.querySelectorAll('#histList li').forEach(li => {
    li.style.display = (statut === 'all' || li.dataset.statut === statut) ? '' : 'none';
  });
}

/* ── Toast notifications ─────────────────────────────────── */
function showToast(text, type = 'success') {
  const icons = { success: 'fas fa-check-circle', error: 'fas fa-times-circle' };
  const tc    = document.getElementById('toast-container');
  const t     = document.createElement('div');
  t.className = `toast-msg ${type}`;
  t.innerHTML = `<i class="${icons[type] || icons.success}" style="font-size:1rem;flex-shrink:0"></i><span>${text}</span>`;
  tc.appendChild(t);
  setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 320); }, 3800);
}

/* Flash PHP → toast */
const flash = document.getElementById('php-flash');
if (flash) {
  showToast(flash.dataset.text, flash.dataset.type === 'success' ? 'success' : 'error');
  flash.remove();
  // Si versement réussi, montrer section historique
  if (flash.dataset.type === 'success') {
    setTimeout(() => showSection('historique', null), 400);
  }
}
</script>
</body>
</html>