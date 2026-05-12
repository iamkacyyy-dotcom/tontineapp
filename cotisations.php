<?php
require_once 'db.php';
$db = getDB();
$message = '';

// ENREGISTRER UNE COTISATION
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $membre_id  = (int)$_POST['membre_id'];
    $tontine_id = (int)$_POST['tontine_id'];
    $montant    = (float)$_POST['montant'];
    $date       = clean($_POST['date_paiement']);
    $statut     = clean($_POST['statut']);
    $remarque   = clean($_POST['remarque']);
    $stmt = $db->prepare("INSERT INTO cotisations (membre_id, tontine_id, montant, date_paiement, statut, remarque) VALUES (?,?,?,?,?,?)");
    $stmt->bind_param('iidsss', $membre_id, $tontine_id, $montant, $date, $statut, $remarque);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => 'Cotisation enregistrée avec succès.'];
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    $db->query("DELETE FROM cotisations WHERE id=" . (int)$_GET['supprimer']);
    $message = ['type' => 'warning', 'text' => 'Cotisation supprimée.'];
}

// FILTRES
$filtTontine = isset($_GET['tontine']) ? (int)$_GET['tontine']  : 0;
$filtStatut  = isset($_GET['statut'])  ? clean($_GET['statut']) : '';
$where = '1=1';
if ($filtTontine) $where .= " AND c.tontine_id = $filtTontine";
if ($filtStatut)  $where .= " AND c.statut = '$filtStatut'";

$cotisations = $db->query("
    SELECT c.*, m.nom, m.prenom, ton.nom AS tontine_nom
    FROM cotisations c
    JOIN membres  m   ON c.membre_id   = m.id
    JOIN tontines ton ON c.tontine_id  = ton.id
    WHERE $where ORDER BY c.date_paiement DESC
");

$membres  = $db->query("SELECT id, nom, prenom FROM membres  WHERE statut='actif'   ORDER BY nom");
$tontines = $db->query("SELECT id, nom, montant_cotisation FROM tontines WHERE statut='active' ORDER BY nom");
$tList    = $db->query("SELECT id, nom FROM tontines ORDER BY nom");

// Stats
$stats = $db->query("
    SELECT
        COUNT(*)                                           AS total,
        SUM(statut='payee')                                AS payees,
        SUM(statut='en_attente')                           AS attente,
        SUM(statut='retard')                               AS retards,
        COALESCE(SUM(CASE WHEN statut='payee' THEN montant END), 0) AS total_collecte
    FROM cotisations c WHERE $where
")->fetch_assoc();

// Notifs non lues
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

// Session
$isAdmin  = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
$userName = $_SESSION['user']['prenom'] ?? 'Admin';
$userInit = strtoupper(substr($userName, 0, 1));

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Cotisations</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&family=DM+Sans:ital,opsz,wght@0,9..40,300;0,9..40,400;0,9..40,500&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/css/bootstrap.min.css">
<style>
/* ════════════════════════════════════════
   TOKENS GLOBAUX
════════════════════════════════════════ */
:root {
  --sb-w:      258px;
  --sb-mini:    66px;
  --top-h:      62px;
  /* dark */
  --bg:         #080c14;
  --bg-sb:      #0c1220;
  --bg-card:    #101828;
  --bg-input:   #141f31;
  --bg-hover:   rgba(255,255,255,.042);
  --bdr:        rgba(255,255,255,.072);
  --bdr-md:     rgba(255,255,255,.13);
  /* accents */
  --gold:       #f0b429;  --gold-d:   rgba(240,180,41,.14);
  --blue:       #3b82f6;  --blue-d:   rgba(59,130,246,.14);
  --green:      #10b981;  --green-d:  rgba(16,185,129,.14);
  --red:        #ef4444;  --red-d:    rgba(239,68,68,.14);
  --purple:     #a78bfa;  --purple-d: rgba(167,139,250,.14);
  --cyan:       #22d3ee;  --cyan-d:   rgba(34,211,238,.14);
  /* text */
  --t1: #f1f5f9; --t2: #8b9cb5; --t3: #4b5e78;
  /* misc */
  --r: 12px; --r-sm: 8px;
  --ease: cubic-bezier(.4,0,.2,1);
  --dur: .26s;
  /* cotisations aliases */
  --accent:   var(--blue);
  --danger:   var(--red);
  --warn:     var(--gold);
  --text:     var(--t1);
  --muted:    var(--t2);
  --radius:   var(--r);
  --surface:  var(--bg-card);
  --border:   var(--bdr);
  --panel:    var(--bg);
}
[data-theme="light"] {
  --bg: #eef2f8; --bg-sb: #101828; --bg-card: #ffffff;
  --bg-input: #f3f6fb; --bg-hover: rgba(0,0,0,.038);
  --bdr: rgba(0,0,0,.08); --bdr-md: rgba(0,0,0,.14);
  --t1: #0f172a; --t2: #475569; --t3: #94a3b8;
  --gold-d:   rgba(240,180,41,.11);
  --blue-d:   rgba(59,130,246,.1);
  --green-d:  rgba(16,185,129,.1);
  --red-d:    rgba(239,68,68,.1);
  --purple-d: rgba(167,139,250,.11);
  --cyan-d:   rgba(34,211,238,.1);
}

/* ════════════════════════════════════════
   RESET
════════════════════════════════════════ */
*,*::before,*::after { box-sizing:border-box; margin:0; padding:0; }
html, body { height:100%; font-family:'Sora', sans-serif; }
body {
  background:var(--bg); color:var(--t1);
  overflow:hidden;
  transition:background var(--dur) var(--ease), color var(--dur) var(--ease);
}
a { text-decoration:none; color:inherit; }
button { font-family:'Sora', sans-serif; }
::-webkit-scrollbar { width:4px; height:4px; }
::-webkit-scrollbar-thumb { background:var(--t3); border-radius:2px; }

/* ════════════════════════════════════════
   SHELL
════════════════════════════════════════ */
.shell { display:flex; height:100vh; overflow:hidden; }

/* ════════════════════════════════════════
   SIDEBAR
════════════════════════════════════════ */
.sidebar {
  width:var(--sb-w); min-width:var(--sb-w);
  background:var(--bg-sb);
  border-right:1px solid var(--bdr);
  display:flex; flex-direction:column;
  height:100vh; position:relative; z-index:200;
  transition:width var(--dur) var(--ease), min-width var(--dur) var(--ease),
              transform var(--dur) var(--ease);
  overflow:hidden;
}
.sidebar.mini { width:var(--sb-mini); min-width:var(--sb-mini); }

.sb-brand {
  height:var(--top-h); display:flex; align-items:center; gap:.85rem;
  padding:0 1.15rem; border-bottom:1px solid var(--bdr);
  flex-shrink:0; overflow:hidden;
}
.sb-logo {
  width:36px; height:36px; border-radius:10px; flex-shrink:0;
  background:linear-gradient(135deg, var(--gold) 0%, #f97316 100%);
  display:flex; align-items:center; justify-content:center;
  font-size:1.1rem; box-shadow:0 4px 16px rgba(240,180,41,.28);
}
.sb-name { overflow:hidden; transition:opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sb-name strong { display:block; font-size:.95rem; font-weight:800; letter-spacing:-.03em; white-space:nowrap; color:var(--t1); }
.sb-name span   { display:block; font-size:.64rem; color:var(--gold); font-weight:700; letter-spacing:.1em; text-transform:uppercase; white-space:nowrap; }
.sidebar.mini .sb-name { opacity:0; width:0; }

.sb-toggle {
  position:absolute; top:calc(var(--top-h)/2); right:-13px;
  transform:translateY(-50%);
  width:26px; height:26px; border-radius:50%;
  background:var(--bg-card); border:1px solid var(--bdr-md);
  color:var(--t2); cursor:pointer; font-size:.62rem;
  display:flex; align-items:center; justify-content:center;
  transition:all var(--dur) var(--ease); z-index:10;
  box-shadow:0 2px 10px rgba(0,0,0,.25);
}
.sb-toggle:hover { background:var(--blue); color:#fff; border-color:var(--blue); }
.sidebar.mini .sb-toggle i { transform:rotate(180deg); }

.sb-body { flex:1; overflow-y:auto; overflow-x:hidden; padding:.75rem 0; }
.sb-body::-webkit-scrollbar { width:3px; }

.sb-sep {
  font-size:.6rem; font-weight:700; letter-spacing:.1em; text-transform:uppercase;
  color:var(--t3); padding:.55rem 1.2rem .25rem; white-space:nowrap;
  transition:opacity var(--dur) var(--ease);
}
.sidebar.mini .sb-sep { opacity:0; }

.nav-link {
  display:flex; align-items:center; gap:.8rem;
  padding:.58rem 1rem; margin:.06rem .5rem;
  border-radius:var(--r-sm); color:var(--t2); font-size:.82rem; font-weight:500;
  white-space:nowrap; overflow:hidden; position:relative;
  transition:background var(--dur) var(--ease), color var(--dur) var(--ease);
}
.nav-link:hover { background:var(--bg-hover); color:var(--t1); }
.nav-link.on { background:var(--blue-d); color:var(--blue); font-weight:700; }
.nav-link.on::before {
  content:''; position:absolute; left:0; top:22%; bottom:22%;
  width:3px; background:var(--blue); border-radius:0 3px 3px 0;
}
.nav-link.adm.on { background:var(--purple-d); color:var(--purple); }
.nav-link.adm.on::before { background:var(--purple); }
.nav-link .ni {
  width:32px; height:32px; border-radius:8px; flex-shrink:0;
  display:flex; align-items:center; justify-content:center; font-size:.88rem;
  transition:background var(--dur) var(--ease);
}
.nav-link:hover .ni, .nav-link.on .ni { background:rgba(255,255,255,.07); }
[data-theme="light"] .nav-link:hover .ni,
[data-theme="light"] .nav-link.on .ni { background:rgba(0,0,0,.06); }
.nav-lbl { flex:1; transition:opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sidebar.mini .nav-lbl { opacity:0; width:0; }
.sidebar.mini .nav-link { justify-content:center; padding:.58rem; margin:.06rem .68rem; }
.nb {
  background:var(--red); color:#fff; border-radius:999px;
  font-size:.6rem; font-weight:700; padding:.08rem .38rem; flex-shrink:0;
  transition:opacity var(--dur) var(--ease);
}
.sidebar.mini .nb { display:none; }
.sidebar.mini .nav-link::after {
  content:attr(data-tip);
  position:absolute; left:calc(100% + 10px); top:50%;
  transform:translateY(-50%);
  background:var(--bg-card); border:1px solid var(--bdr-md);
  color:var(--t1); font-size:.74rem; font-weight:600;
  padding:.3rem .7rem; border-radius:7px; white-space:nowrap;
  pointer-events:none; opacity:0;
  transition:opacity .15s var(--ease); z-index:999;
  box-shadow:0 6px 22px rgba(0,0,0,.3);
}
.sidebar.mini .nav-link:hover::after { opacity:1; }

.sb-foot {
  border-top:1px solid var(--bdr); padding:.8rem 1rem;
  display:flex; align-items:center; gap:.7rem; flex-shrink:0; overflow:hidden;
}
.sb-av {
  width:36px; height:36px; border-radius:10px; flex-shrink:0;
  background:linear-gradient(135deg, var(--blue), var(--purple));
  display:flex; align-items:center; justify-content:center;
  font-size:.82rem; font-weight:700; color:#fff;
}
.sb-pi { overflow:hidden; transition:opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sb-pn { font-size:.81rem; font-weight:700; color:var(--t1); white-space:nowrap; }
.sb-pr { font-size:.67rem; color:var(--t2); white-space:nowrap; }
.sidebar.mini .sb-pi { opacity:0; width:0; }
.sidebar.mini .sb-foot { justify-content:center; }

/* ════════════════════════════════════════
   MAIN
════════════════════════════════════════ */
.main { flex:1; display:flex; flex-direction:column; overflow:hidden; min-width:0; }

/* ════════════════════════════════════════
   TOPBAR
════════════════════════════════════════ */
.topbar {
  height:var(--top-h); min-height:var(--top-h);
  background:rgba(8,12,20,.88);
  border-bottom:1px solid var(--bdr);
  backdrop-filter:blur(14px); -webkit-backdrop-filter:blur(14px);
  display:flex; align-items:center; gap:.7rem;
  padding:0 1.5rem; z-index:100; flex-shrink:0;
}
[data-theme="light"] .topbar { background:rgba(238,242,248,.9); }
.tp-burger {
  display:none; width:36px; height:36px; border-radius:var(--r-sm);
  background:none; border:1px solid var(--bdr); color:var(--t2);
  cursor:pointer; font-size:.95rem; align-items:center; justify-content:center;
  transition:all var(--dur) var(--ease);
}
.tp-burger:hover { background:var(--bg-hover); color:var(--t1); }
.breadcrumb { display:flex; align-items:center; gap:.4rem; font-size:.78rem; color:var(--t2); flex-shrink:0; }
.breadcrumb .cur { color:var(--t1); font-weight:700; }
.breadcrumb .sep { color:var(--t3); }

.tp-search { flex:1; max-width:320px; margin:0 auto; position:relative; }
.tp-search input {
  width:100%; background:var(--bg-input); border:1px solid var(--bdr);
  color:var(--t1); border-radius:999px; padding:.4rem 1rem .4rem 2.3rem;
  font-size:.79rem; font-family:'Sora', sans-serif; outline:none;
  transition:border-color .2s, box-shadow .2s;
}
.tp-search input::placeholder { color:var(--t3); }
.tp-search input:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(59,130,246,.12); }
.tp-search .si { position:absolute; left:.8rem; top:50%; transform:translateY(-50%); color:var(--t3); font-size:.76rem; pointer-events:none; }

.tp-right { display:flex; align-items:center; gap:.45rem; margin-left:auto; }
.icon-btn {
  width:36px; height:36px; border-radius:var(--r-sm);
  background:none; border:1px solid var(--bdr);
  color:var(--t2); cursor:pointer; font-size:.88rem;
  display:flex; align-items:center; justify-content:center;
  position:relative; transition:all var(--dur) var(--ease);
}
.icon-btn:hover { background:var(--bg-hover); color:var(--t1); border-color:var(--bdr-md); }
.ndot {
  position:absolute; top:5px; right:5px;
  width:7px; height:7px; border-radius:50%;
  background:var(--red); border:2px solid var(--bg);
  animation:ndot-pulse 2s ease infinite;
}
@keyframes ndot-pulse { 0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 4px rgba(239,68,68,0)}}

.lang-wrap { position:relative; }
.lang-btn {
  display:flex; align-items:center; gap:.3rem;
  background:none; border:1px solid var(--bdr); color:var(--t2);
  border-radius:var(--r-sm); padding:0 .7rem; height:36px;
  font-size:.75rem; font-weight:700; cursor:pointer;
  transition:all var(--dur) var(--ease);
}
.lang-btn:hover { background:var(--bg-hover); color:var(--t1); border-color:var(--bdr-md); }
.lang-dd {
  position:absolute; top:calc(100% + .45rem); right:0;
  background:var(--bg-card); border:1px solid var(--bdr-md);
  border-radius:var(--r); min-width:145px; overflow:hidden;
  box-shadow:0 18px 52px rgba(0,0,0,.4);
  opacity:0; visibility:hidden; transform:translateY(-5px);
  transition:all .2s var(--ease); z-index:999;
}
.lang-dd.open { opacity:1; visibility:visible; transform:translateY(0); }
.lang-opt {
  display:flex; align-items:center; gap:.6rem; padding:.58rem 1rem;
  font-size:.79rem; font-weight:500; cursor:pointer; color:var(--t2);
  transition:background var(--dur) var(--ease), color var(--dur) var(--ease);
}
.lang-opt:hover { background:var(--bg-hover); color:var(--t1); }
.lang-opt.on { color:var(--blue); font-weight:700; }

.user-chip {
  display:flex; align-items:center; gap:.5rem;
  background:var(--bg-input); border:1px solid var(--bdr);
  border-radius:999px; padding:.25rem .7rem .25rem .25rem;
  cursor:pointer; transition:border-color var(--dur) var(--ease);
}
.user-chip:hover { border-color:var(--bdr-md); }
.chip-av {
  width:27px; height:27px; border-radius:50%;
  background:linear-gradient(135deg, var(--blue), var(--purple));
  display:flex; align-items:center; justify-content:center;
  font-size:.68rem; font-weight:700; color:#fff; flex-shrink:0;
}
.chip-name { font-size:.76rem; font-weight:700; color:var(--t1); }

/* ════════════════════════════════════════
   PAGE
════════════════════════════════════════ */
.page {
  flex:1; overflow-y:auto; padding:1.6rem 1.6rem 2.5rem;
  scroll-behavior:smooth;
}
.page::-webkit-scrollbar { width:4px; }
.page::-webkit-scrollbar-thumb { background:var(--t3); border-radius:2px; }

/* ════════════════════════════════════════
   COTISATIONS — STYLES PAGE
════════════════════════════════════════ */

.cot-header {
  display:flex; align-items:center; justify-content:space-between;
  flex-wrap:wrap; gap:1rem; margin-bottom:1.75rem;
  animation:fsd .45s var(--ease) both;
}
.page-title {
  font-size:clamp(1.3rem,2.4vw,1.65rem);
  font-weight:800; letter-spacing:-.04em; color:var(--t1);
  display:flex; align-items:center; gap:.55rem;
}
.page-subtitle { color:var(--t2); font-size:.82rem; margin-top:.25rem; }

/* Stats strip */
.stats-strip {
  display:grid; grid-template-columns:repeat(auto-fit,minmax(145px,1fr));
  gap:.85rem; margin-bottom:1.4rem;
}
.stat-card {
  background:var(--bg-card); border:1px solid var(--bdr);
  border-radius:var(--r); padding:1.1rem 1.25rem;
  display:flex; align-items:center; gap:.85rem;
  transition:transform var(--dur) var(--ease), box-shadow var(--dur) var(--ease),
              border-color var(--dur) var(--ease);
  animation:fu .4s var(--ease) both;
}
.stat-card:nth-child(2){animation-delay:.07s}
.stat-card:nth-child(3){animation-delay:.14s}
.stat-card:nth-child(4){animation-delay:.21s}
.stat-card:nth-child(5){animation-delay:.28s}
.stat-card:hover { transform:translateY(-2px); box-shadow:0 8px 28px rgba(0,0,0,.2); border-color:var(--bdr-md); }
.stat-icon {
  width:42px; height:42px; border-radius:10px;
  display:flex; align-items:center; justify-content:center;
  font-size:.95rem; flex-shrink:0;
}
.si-total  { background:var(--blue-d);  color:var(--blue);  }
.si-green  { background:var(--green-d); color:var(--green); }
.si-warn   { background:var(--gold-d);  color:var(--gold);  }
.si-danger { background:var(--red-d);   color:var(--red);   }
.si-money  { background:var(--purple-d);color:var(--purple);}
.stat-val {
  font-family:'JetBrains Mono', monospace;
  font-size:1.5rem; font-weight:700; line-height:1; color:var(--t1);
}
.stat-val.sm { font-size:.95rem; }
.stat-lbl { font-size:.75rem; color:var(--t2); margin-top:.15rem; }

/* Filter bar */
.filter-bar {
  background:var(--bg-card); border:1px solid var(--bdr);
  border-radius:var(--r); padding:.85rem 1.1rem;
  display:flex; align-items:center; flex-wrap:wrap;
  gap:.75rem; margin-bottom:1.25rem;
  box-shadow:0 2px 8px rgba(0,0,0,.08);
}
.filter-bar label { font-size:.7rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; color:var(--t3); }
.filter-bar select {
  border:1px solid var(--bdr); border-radius:9px;
  font-family:inherit; font-size:.82rem; color:var(--t1);
  padding:.42rem .8rem; background:var(--bg-input); outline:none;
  transition:border-color var(--dur) var(--ease), box-shadow var(--dur) var(--ease); cursor:pointer;
}
.filter-bar select:focus { border-color:var(--blue); box-shadow:0 0 0 3px rgba(59,130,246,.12); }
.filter-bar select option { background:var(--bg-card); color:var(--t1); }
.btn-filter {
  padding:.42rem 1.1rem; border-radius:999px;
  border:1px solid var(--blue); color:var(--blue);
  background:var(--bg-card); font-family:inherit; font-size:.82rem;
  font-weight:600; cursor:pointer;
  transition:all var(--dur) var(--ease);
}
.btn-filter:hover { background:var(--blue); color:#fff; box-shadow:0 3px 10px rgba(59,130,246,.3); }
.btn-reset {
  padding:.42rem .9rem; border-radius:999px;
  border:1px solid var(--bdr); color:var(--t2);
  background:var(--bg-card); font-family:inherit; font-size:.82rem;
  cursor:pointer; transition:all var(--dur) var(--ease); text-decoration:none;
  display:inline-flex; align-items:center; gap:.35rem;
}
.btn-reset:hover { border-color:var(--red); color:var(--red); }
.filter-bar .ms-auto { margin-left:auto; }

/* Search inline */
.search-wrap { position:relative; }
.search-wrap .s-icon {
  position:absolute; left:11px; top:50%; transform:translateY(-50%);
  color:var(--t3); font-size:.78rem; pointer-events:none;
}
.search-wrap input {
  padding:.42rem 2.2rem .42rem 2rem;
  border:1px solid var(--bdr); border-radius:999px;
  font-family:inherit; font-size:.82rem; color:var(--t1);
  background:var(--bg-input); outline:none; width:200px;
  transition:border-color var(--dur) var(--ease), box-shadow var(--dur) var(--ease), width var(--dur) var(--ease);
}
.search-wrap input::placeholder { color:var(--t3); }
.search-wrap input:focus {
  border-color:var(--blue); box-shadow:0 0 0 3px rgba(59,130,246,.12); width:240px;
}

/* Table card */
.table-card {
  background:var(--bg-card); border:1px solid var(--bdr);
  border-radius:var(--r); overflow:hidden;
  animation:fu .45s .18s var(--ease) both;
}
.table-card table { width:100%; border-collapse:collapse; }
.table-card thead tr { background:rgba(255,255,255,.025); }
[data-theme="light"] .table-card thead tr { background:rgba(0,0,0,.025); }
.table-card thead th {
  font-family:'Sora', sans-serif; font-weight:700;
  font-size:.67rem; letter-spacing:.08em; text-transform:uppercase;
  padding:.82rem 1rem; white-space:nowrap; color:var(--t3);
  border-bottom:1px solid var(--bdr);
}
.table-card thead th.sortable { cursor:pointer; user-select:none; }
.table-card thead th.sortable:hover { color:var(--t1); }
.table-card thead th.sorted .sort-icon { color:var(--green); }
.table-card thead th .sort-icon { margin-left:.35rem; opacity:.4; font-size:.68rem; }
.table-card tbody tr {
  border-bottom:1px solid rgba(255,255,255,.033);
  transition:background var(--dur) var(--ease);
  animation:rowIn .32s ease both;
}
[data-theme="light"] .table-card tbody tr { border-bottom-color:rgba(0,0,0,.04); }
.table-card tbody tr:last-child { border-bottom:none; }
.table-card tbody tr:hover { background:var(--bg-hover); }
.table-card tbody td { padding:.82rem 1rem; font-size:.84rem; vertical-align:middle; color:var(--t1); }

/* Row stagger */
<?php for ($i = 0; $i < 40; $i++): ?>
.table-card tbody tr:nth-child(<?= $i+1 ?>) { animation-delay:<?= $i*.04 ?>s; }
<?php endfor; ?>

/* Avatar chip */
.membre-chip { display:flex; align-items:center; gap:.6rem; }
.avatar {
  width:34px; height:34px; border-radius:50%;
  display:flex; align-items:center; justify-content:center;
  font-family:'Sora', sans-serif; font-weight:700; font-size:.72rem;
  flex-shrink:0; color:#fff;
}
.av-0{background:linear-gradient(135deg,#667eea,#764ba2)}
.av-1{background:linear-gradient(135deg,#f7971e,#ffd200)}
.av-2{background:linear-gradient(135deg,#00c896,#00a878)}
.av-3{background:linear-gradient(135deg,#f953c6,#b91d73)}
.av-4{background:linear-gradient(135deg,#1a6cff,#0050d8)}
.av-5{background:linear-gradient(135deg,#ff6b6b,#ee0979)}
.av-6{background:linear-gradient(135deg,#43e97b,#38f9d7)}
.av-7{background:linear-gradient(135deg,#fa709a,#fee140)}

/* Montant */
.montant-cell { font-family:'JetBrains Mono',monospace; font-weight:700; font-size:.9rem; color:var(--t1); }

/* Badges statut */
.badge-statut {
  display:inline-flex; align-items:center; gap:.3rem;
  padding:.22rem .62rem; border-radius:999px;
  font-size:.7rem; font-weight:700; letter-spacing:.03em;
}
.badge-statut::before { content:''; width:6px; height:6px; border-radius:50%; background:currentColor; }
.badge-payee      { background:var(--green-d); color:var(--green); }
.badge-payee::before      { animation:blink 1.6s ease infinite; }
.badge-en_attente { background:var(--gold-d);  color:var(--gold);  }
.badge-retard     { background:var(--red-d);   color:var(--red);   }
@keyframes blink { 0%,100%{opacity:1}50%{opacity:.3} }

/* Tontine chip */
.tontine-chip {
  display:inline-flex; align-items:center; gap:.35rem;
  font-size:.78rem; color:var(--blue);
  background:var(--blue-d); border-radius:6px;
  padding:.2rem .55rem; font-weight:500;
}

/* Action buttons */
.btn-act {
  width:30px; height:30px; border-radius:7px;
  border:1px solid var(--bdr); background:none;
  display:inline-flex; align-items:center; justify-content:center;
  cursor:pointer; font-size:.74rem; color:var(--t2);
  transition:all var(--dur) var(--ease); text-decoration:none;
}
.btn-act:hover { border-color:var(--red); color:var(--red); background:var(--red-d); }

/* Primary button */
.btn-prim {
  display:inline-flex; align-items:center; gap:.42rem;
  padding:.52rem 1.2rem; background:var(--blue); color:#fff;
  border:none; border-radius:999px; font-family:'Sora', sans-serif;
  font-weight:700; font-size:.82rem; cursor:pointer;
  transition:all .2s var(--ease); box-shadow:0 4px 14px rgba(59,130,246,.35);
  white-space:nowrap;
}
.btn-prim:hover { background:#2563eb; transform:translateY(-2px); box-shadow:0 8px 24px rgba(59,130,246,.45); color:#fff; }

/* Empty state */
#emptyState { text-align:center; padding:3rem 1rem; color:var(--t3); font-size:.85rem; }
#emptyState i { display:block; font-size:1.6rem; margin-bottom:.6rem; opacity:.45; }

/* Cotisation resume in modal */
#cot-resume {
  background:linear-gradient(135deg,#0d1117,#1e2a3a);
  border-radius:10px; padding:1rem 1.2rem;
  display:none; margin-top:.5rem;
  border:1px solid var(--bdr);
  animation:fu .3s ease;
}
[data-theme="light"] #cot-resume { background:linear-gradient(135deg,#1e293b,#0f172a); }
#cot-resume .cot-title { color:#94a3b8; font-size:.72rem; font-weight:700; letter-spacing:.06em; text-transform:uppercase; margin-bottom:.4rem; }
#cot-resume .cot-amount { font-family:'JetBrains Mono',monospace; font-size:1.8rem; font-weight:700; color:#fff; line-height:1; }
#cot-resume .cot-tontine { color:var(--green); font-size:.82rem; margin-top:.25rem; }

/* Modal */
.modal-content { border-radius:var(--r); border:none; box-shadow:0 24px 60px rgba(0,0,0,.45); overflow:hidden; }
.modal-header  { background:var(--bg-sb); color:var(--t1); padding:1rem 1.3rem; border-bottom:1px solid var(--bdr); }
.modal-title   { font-weight:800; font-size:.95rem; }
.modal-header .btn-close { filter:invert(1); opacity:.6; }
.modal-body    { background:var(--bg-card); padding:1.3rem; }
.modal-footer  { background:var(--bg-input); border-top:1px solid var(--bdr); padding:.8rem 1.3rem; }
.form-label    { font-size:.74rem; font-weight:700; letter-spacing:.05em; text-transform:uppercase; color:var(--t2); margin-bottom:.3rem; }
.form-control, .form-select {
  border:1px solid var(--bdr); border-radius:9px; font-family:'Sora', sans-serif;
  font-size:.84rem; background:var(--bg-input); color:var(--t1); padding:.5rem .85rem;
  transition:border-color .2s, box-shadow .2s;
}
.form-control:focus, .form-select:focus {
  border-color:var(--blue); box-shadow:0 0 0 3px rgba(59,130,246,.12);
  background:var(--bg-input); color:var(--t1); outline:none;
}
.form-select option { background:var(--bg-card); color:var(--t1); }
.btn-cancel-m {
  padding:.48rem 1.1rem; border-radius:999px;
  border:1px solid var(--bdr); background:none; color:var(--t2);
  font-family:'Sora', sans-serif; font-size:.8rem; cursor:pointer;
  transition:all var(--dur) var(--ease);
}
.btn-cancel-m:hover { border-color:var(--bdr-md); color:var(--t1); }

/* Confirm overlay */
#confirm-overlay {
  position:fixed; inset:0; background:rgba(0,0,0,.6);
  backdrop-filter:blur(6px); z-index:10000;
  display:none; place-items:center;
}
#confirm-overlay.show { display:grid; }
#confirm-box {
  background:var(--bg-card); border:1px solid var(--bdr-md);
  border-radius:var(--r); padding:2rem; max-width:340px; width:90%;
  box-shadow:0 24px 60px rgba(0,0,0,.5);
  animation:scaleIn .3s cubic-bezier(.34,1.56,.64,1); text-align:center;
}
.confirm-icon-wrap {
  width:52px; height:52px; border-radius:50%;
  background:var(--red-d); color:var(--red); font-size:1.3rem;
  display:flex; align-items:center; justify-content:center;
  margin:0 auto 1rem;
}
#confirm-box h6 { font-weight:800; font-size:1rem; margin-bottom:.35rem; color:var(--t1); }
#confirm-box p  { font-size:.83rem; color:var(--t2); margin-bottom:1.3rem; }
.confirm-actions { display:flex; gap:.6rem; justify-content:center; }
.btn-confirm-del {
  padding:.5rem 1.15rem; border-radius:999px;
  border:none; background:var(--red); color:#fff;
  font-family:'Sora', sans-serif; font-size:.8rem; font-weight:700; cursor:pointer;
  box-shadow:0 4px 12px rgba(239,68,68,.4);
  transition:all var(--dur) var(--ease); text-decoration:none;
}
.btn-confirm-del:hover { background:#dc2626; transform:translateY(-1px); color:#fff; }

/* Toast */
#toast-container { position:fixed; bottom:1.5rem; right:1.5rem; z-index:9999; display:flex; flex-direction:column; gap:.5rem; }
.toast-msg {
  display:flex; align-items:center; gap:.7rem;
  padding:.8rem 1.2rem; background:var(--bg-card);
  border:1px solid var(--bdr-md); color:var(--t1);
  border-radius:var(--r); font-size:.83rem;
  box-shadow:0 18px 48px rgba(0,0,0,.4); min-width:240px;
  animation:toastIn .35s cubic-bezier(.34,1.56,.64,1) both;
  border-left:3px solid var(--green);
}
.toast-msg.warn { border-left-color:var(--gold); }
.toast-msg.out  { animation:toastOut .3s ease forwards; }

/* Mobile overlay */
.sb-overlay { display:none; position:fixed; inset:0; z-index:150; background:rgba(0,0,0,.55); backdrop-filter:blur(3px); }
.sb-overlay.show { display:block; }

/* Loader */
#loader {
  position:fixed; inset:0; z-index:9999; background:var(--bg);
  display:flex; align-items:center; justify-content:center;
  transition:opacity .4s var(--ease), visibility .4s var(--ease);
}
#loader.out { opacity:0; visibility:hidden; pointer-events:none; }
.lr { width:44px; height:44px; border:3px solid var(--bdr); border-top-color:var(--gold); border-radius:50%; animation:spin .7s linear infinite; }

/* Keyframes */
@keyframes fsd    { from{opacity:0;transform:translateY(-12px)} to{opacity:1;transform:none} }
@keyframes fu     { from{opacity:0;transform:translateY(14px)}  to{opacity:1;transform:none} }
@keyframes rowIn  { from{opacity:0;transform:translateX(-6px)}  to{opacity:1;transform:none} }
@keyframes scaleIn{ from{opacity:0;transform:scale(.85)}        to{opacity:1;transform:none} }
@keyframes toastIn { from{opacity:0;transform:translateX(30px) scale(.9)} to{opacity:1;transform:none} }
@keyframes toastOut{ to{opacity:0;transform:translateX(30px) scale(.9)} }
@keyframes spin   { to{transform:rotate(360deg)} }
@keyframes pulse  { 0%,100%{box-shadow:0 0 0 0 rgba(16,185,129,.4)}50%{box-shadow:0 0 0 4px rgba(16,185,129,0)} }

/* ── Responsive ─────────────────────────────────────────── */
@media (max-width:900px) {
  .sidebar { position:fixed; left:0; top:0; transform:translateX(-100%); }
  .sidebar.mob-open { transform:translateX(0); }
  .tp-burger { display:flex; }
  .tp-search { max-width:190px; }
  .page { padding:1.1rem .9rem 2rem; }
}
@media (max-width:768px) {
  .table-card thead th:nth-child(6),
  .table-card tbody td:nth-child(6) { display:none; }
}
@media (max-width:540px) {
  .table-card thead th:nth-child(4),
  .table-card tbody td:nth-child(4) { display:none; }
  .stats-strip { grid-template-columns:repeat(2,1fr); }
  .stats-strip .stat-card:last-child { grid-column:1/-1; }
  .tp-search { display:none; }
}
</style>
</head>
<body>

<div id="loader"><div class="lr"></div></div>
<div class="sb-overlay" id="sbo" onclick="closeSb()"></div>

<div class="shell">

<!-- ══════════════════════ SIDEBAR ══════════════════════ -->
<aside class="sidebar" id="sb">

  <a href="index.php" class="sb-brand">
    <div class="sb-logo">🪙</div>
    <div class="sb-name">
      <strong>TontineApp</strong>
      <span>Cameroun</span>
    </div>
  </a>

  <button class="sb-toggle" id="sbToggle" title="Réduire">
    <i class="fas fa-chevron-left"></i>
  </button>

  <div class="sb-body">

    <div class="sb-sep">Principal</div>

    <a href="index.php"       class="nav-link"    data-tip="Dashboard">
      <div class="ni"><i class="fas fa-chart-pie"></i></div>
      <span class="nav-lbl">Tableau de bord</span>
    </a>
    <a href="membres.php"     class="nav-link"    data-tip="Membres">
      <div class="ni"><i class="fas fa-users"></i></div>
      <span class="nav-lbl">Membres</span>
    </a>
    <a href="tontines.php"    class="nav-link"    data-tip="Tontines">
      <div class="ni"><i class="fas fa-piggy-bank"></i></div>
      <span class="nav-lbl">Tontines</span>
    </a>
    <a href="cotisations.php" class="nav-link on" data-tip="Cotisations">
      <div class="ni"><i class="fas fa-coins"></i></div>
      <span class="nav-lbl">Cotisations</span>
    </a>
    <a href="tours.php"       class="nav-link"    data-tip="Tours">
      <div class="ni"><i class="fas fa-rotate"></i></div>
      <span class="nav-lbl">Tours</span>
    </a>
    <a href="admin_settings.php" class="nav-link" data-tip="Paramètres">
      <div class="ni"><i class="fas fa-sliders"></i></div>
      <span class="nav-lbl">Paramètres</span>
    </a>

    <div class="sb-sep">Gestion</div>

    <a href="notifications.php" class="nav-link" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div>
      <span class="nav-lbl">Notifications</span>
      <?php if ($nbNotifs > 0): ?><span class="nb"><?= $nbNotifs ?></span><?php endif; ?>
    </a>
    <a href="rapports.php"    class="nav-link"    data-tip="Rapports">
      <div class="ni"><i class="fas fa-file-chart-column"></i></div>
      <span class="nav-lbl">Rapports</span>
    </a>

    <?php if ($isAdmin): ?>
    <div class="sb-sep">Administration</div>
    <a href="admin_users.php" class="nav-link adm" data-tip="Utilisateurs">
      <div class="ni"><i class="fas fa-users-cog"></i></div>
      <span class="nav-lbl">Utilisateurs</span>
    </a>
    <a href="parametres.php"  class="nav-link adm" data-tip="Paramètres avancés">
      <div class="ni"><i class="fas fa-sliders"></i></div>
      <span class="nav-lbl">Paramètres</span>
    </a>
    <?php endif; ?>

  </div>

  <div class="sb-foot">
    <div class="sb-av"><?= h($userInit) ?></div>
    <div class="sb-pi">
      <div class="sb-pn"><?= h($userName) ?></div>
      <div class="sb-pr"><?= $isAdmin ? 'Administrateur' : 'Membre' ?></div>
    </div>
  </div>

</aside>

<!-- ══════════════════════ MAIN ══════════════════════ -->
<div class="main">

  <!-- TOPBAR -->
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()">
      <i class="fas fa-bars"></i>
    </button>

    <nav class="breadcrumb">
      <a href="index.php">TontineApp</a>
      <span class="sep">/</span>
      <span class="cur">Cotisations</span>
    </nav>

    <div class="tp-search">
      <i class="fas fa-search si"></i>
      <input type="text" id="topbarSearch" placeholder="Rechercher…">
    </div>

    <div class="tp-right">
      <button class="icon-btn" title="Notifications">
        <i class="fas fa-bell"></i>
        <?php if ($nbNotifs > 0): ?><span class="ndot"></span><?php endif; ?>
      </button>

      <button class="icon-btn" id="themeBtn" title="Changer thème">
        <i class="fas fa-moon" id="themeIco"></i>
      </button>

      <div class="lang-wrap">
        <button class="lang-btn" id="langBtn">
          <span id="cFlag">🇫🇷</span>
          <span id="cCode">FR</span>
          <i class="fas fa-chevron-down" style="font-size:.52rem;opacity:.5"></i>
        </button>
        <div class="lang-dd" id="langDd">
          <div class="lang-opt on" data-l="fr">🇫🇷 Français</div>
          <div class="lang-opt"    data-l="en">🇬🇧 English</div>
          <div class="lang-opt"    data-l="es">🇪🇸 Español</div>
        </div>
      </div>

      <div class="user-chip">
        <div class="chip-av"><?= h($userInit) ?></div>
        <span class="chip-name"><?= h($userName) ?></span>
      </div>
    </div>
  </header>

  <!-- ══════ PAGE CONTENT ══════ -->
  <main class="page">

    <?php if ($message): ?>
    <div id="php-flash" data-type="<?= $message['type'] ?>" data-text="<?= h($message['text']) ?>" style="display:none"></div>
    <?php endif; ?>

    <!-- Header -->
    <div class="cot-header">
      <div>
        <div class="page-title">
          <i class="fas fa-coins" style="color:var(--blue)"></i>
          Cotisations
        </div>
        <div class="page-subtitle">Enregistrer et suivre les paiements</div>
      </div>
      <button class="btn-prim" data-bs-toggle="modal" data-bs-target="#modalAjout">
        <i class="fas fa-plus"></i> Enregistrer un paiement
      </button>
    </div>

    <!-- Stats -->
    <div class="stats-strip">
      <div class="stat-card">
        <div class="stat-icon si-total"><i class="fas fa-list-ul"></i></div>
        <div>
          <div class="stat-val" data-count="<?= (int)$stats['total'] ?>">0</div>
          <div class="stat-lbl">Total</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-green"><i class="fas fa-check-circle"></i></div>
        <div>
          <div class="stat-val" data-count="<?= (int)$stats['payees'] ?>">0</div>
          <div class="stat-lbl">Payées</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-warn"><i class="fas fa-clock"></i></div>
        <div>
          <div class="stat-val" data-count="<?= (int)$stats['attente'] ?>">0</div>
          <div class="stat-lbl">En attente</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-danger"><i class="fas fa-exclamation-triangle"></i></div>
        <div>
          <div class="stat-val" data-count="<?= (int)$stats['retards'] ?>">0</div>
          <div class="stat-lbl">Retards</div>
        </div>
      </div>
      <div class="stat-card">
        <div class="stat-icon si-money"><i class="fas fa-coins"></i></div>
        <div>
          <div class="stat-val sm" id="totalCollecte">—</div>
          <div class="stat-lbl">FCFA collectés</div>
        </div>
      </div>
    </div>

    <!-- Filtres -->
    <form method="GET" class="filter-bar">
      <label><i class="fas fa-piggy-bank me-1"></i>Tontine</label>
      <select name="tontine">
        <option value="">Toutes</option>
        <?php while ($t = $tList->fetch_assoc()): ?>
        <option value="<?= $t['id'] ?>" <?= $filtTontine == $t['id'] ? 'selected' : '' ?>><?= h($t['nom']) ?></option>
        <?php endwhile; ?>
      </select>

      <label><i class="fas fa-tag me-1"></i>Statut</label>
      <select name="statut">
        <option value="">Tous</option>
        <option value="payee"      <?= $filtStatut=='payee'?'selected':''      ?>>✅ Payée</option>
        <option value="en_attente" <?= $filtStatut=='en_attente'?'selected':'' ?>>⏳ En attente</option>
        <option value="retard"     <?= $filtStatut=='retard'?'selected':''     ?>>🔴 Retard</option>
      </select>

      <button type="submit" class="btn-filter"><i class="fas fa-filter me-1"></i>Filtrer</button>
      <?php if ($filtTontine || $filtStatut): ?>
      <a href="cotisations.php" class="btn-reset"><i class="fas fa-times"></i>Réinitialiser</a>
      <?php endif; ?>

      <div class="search-wrap ms-auto">
        <i class="fas fa-search s-icon"></i>
        <input type="text" id="liveSearch" placeholder="Rechercher… (Ctrl+K)" autocomplete="off">
      </div>
    </form>

    <!-- Table -->
    <div class="table-card">
      <table>
        <thead>
          <tr>
            <th>Membre</th>
            <th>Tontine</th>
            <th class="sortable" data-col="2">Montant <i class="fas fa-sort sort-icon"></i></th>
            <th class="sortable" data-col="3">Date <i class="fas fa-sort sort-icon"></i></th>
            <th>Statut</th>
            <th>Remarque</th>
            <th></th>
          </tr>
        </thead>
        <tbody id="cotBody">
        <?php
        $cotisations->data_seek(0);
        while ($c = $cotisations->fetch_assoc()):
            $initials = strtoupper(mb_substr($c['prenom'],0,1).mb_substr($c['nom'],0,1));
            $avClass  = 'av-' . ($c['membre_id'] % 8);
            $deleteUrl = '?supprimer='.$c['id'].($filtTontine?"&tontine=$filtTontine":'').($filtStatut?"&statut=$filtStatut":'');
        ?>
          <tr data-search="<?= strtolower(h($c['prenom'].' '.$c['nom'].' '.$c['tontine_nom'])) ?>"
              data-montant="<?= $c['montant'] ?>"
              data-date="<?= $c['date_paiement'] ?>">
            <td>
              <div class="membre-chip">
                <div class="avatar <?= $avClass ?>"><?= $initials ?></div>
                <div>
                  <div style="font-weight:600;font-size:.84rem"><?= h($c['prenom'].' '.$c['nom']) ?></div>
                </div>
              </div>
            </td>
            <td>
              <span class="tontine-chip"><i class="fas fa-piggy-bank"></i><?= h($c['tontine_nom']) ?></span>
            </td>
            <td class="montant-cell">
              <?= number_format($c['montant'],0,',',' ') ?>
              <span style="font-size:.72rem;color:var(--t2);font-weight:400"> FCFA</span>
            </td>
            <td style="color:var(--t2);font-size:.8rem;font-family:'JetBrains Mono',monospace">
              <?= date('d/m/Y', strtotime($c['date_paiement'])) ?>
            </td>
            <td>
              <span class="badge-statut badge-<?= $c['statut'] ?>">
                <?= ucfirst(str_replace('_',' ',$c['statut'])) ?>
              </span>
            </td>
            <td style="color:var(--t2);font-size:.8rem;max-width:160px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap">
              <?= $c['remarque'] ? h($c['remarque']) : '<span style="color:var(--t3)">—</span>' ?>
            </td>
            <td>
              <a href="#" class="btn-act"
                onclick="confirmDelete('<?= $deleteUrl ?>', '<?= h($c['prenom'].' '.$c['nom']) ?>', '<?= number_format($c['montant'],0,',',' ') ?>'); return false;"
                title="Supprimer">
                <i class="fas fa-trash"></i>
              </a>
            </td>
          </tr>
        <?php endwhile; ?>
        </tbody>
      </table>
      <div id="emptyState" style="display:none">
        <i class="fas fa-search-dollar"></i>
        <p>Aucune cotisation ne correspond à votre recherche.</p>
      </div>
    </div>

  </main>
</div><!-- /main -->
</div><!-- /shell -->

<!-- ══ MODAL ENREGISTREMENT ══ -->
<div class="modal fade" id="modalAjout" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <form method="POST">
    <div class="modal-header">
      <h5 class="modal-title"><i class="fas fa-coins me-2" style="color:var(--blue)"></i>Enregistrer un paiement</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body row g-3">
      <div class="col-6">
        <label class="form-label">Membre *</label>
        <select name="membre_id" id="selMembre" class="form-select" required>
          <option value="">— Choisir —</option>
          <?php $membres->data_seek(0); while ($m = $membres->fetch_assoc()): ?>
          <option value="<?= $m['id'] ?>"><?= h($m['prenom'].' '.$m['nom']) ?></option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-6">
        <label class="form-label">Tontine *</label>
        <select name="tontine_id" id="selTontine" class="form-select" required>
          <option value="">— Choisir —</option>
          <?php $tontines->data_seek(0); while ($t = $tontines->fetch_assoc()): ?>
          <option value="<?= $t['id'] ?>" data-montant="<?= $t['montant_cotisation'] ?>" data-nom="<?= h($t['nom']) ?>">
            <?= h($t['nom']) ?>
          </option>
          <?php endwhile; ?>
        </select>
      </div>
      <div class="col-6">
        <label class="form-label">Montant (FCFA) *</label>
        <input type="number" name="montant" id="inpMontant" class="form-control" required min="1" placeholder="0">
        <div id="cot-resume">
          <div class="cot-title">Cotisation à enregistrer</div>
          <div class="cot-amount" id="resumeAmount">—</div>
          <div class="cot-tontine" id="resumeTontine"></div>
        </div>
      </div>
      <div class="col-6">
        <label class="form-label">Date de paiement *</label>
        <input type="date" name="date_paiement" class="form-control" required value="<?= date('Y-m-d') ?>">
      </div>
      <div class="col-6">
        <label class="form-label">Statut</label>
        <select name="statut" class="form-select">
          <option value="payee">✅ Payée</option>
          <option value="en_attente">⏳ En attente</option>
          <option value="retard">🔴 Retard</option>
        </select>
      </div>
      <div class="col-12">
        <label class="form-label">Remarque</label>
        <input type="text" name="remarque" class="form-control" placeholder="Optionnel…">
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-cancel-m" data-bs-dismiss="modal">Annuler</button>
      <button type="submit" class="btn-prim"><i class="fas fa-save me-1"></i>Enregistrer</button>
    </div>
    </form>
  </div></div>
</div>

<!-- ══ CONFIRM SUPPRESSION ══ -->
<div id="confirm-overlay">
  <div id="confirm-box">
    <div class="confirm-icon-wrap"><i class="fas fa-trash"></i></div>
    <h6>Supprimer cette cotisation ?</h6>
    <p id="confirm-desc">Cette action est irréversible.</p>
    <div class="confirm-actions">
      <button class="btn-cancel-m" onclick="closeConfirm()">Annuler</button>
      <a href="#" id="confirm-yes" class="btn-confirm-del"><i class="fas fa-trash me-1"></i>Supprimer</a>
    </div>
  </div>
</div>

<div id="toast-container"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
/* ── Theme ─────────────────────────────────────────────── */
let theme = localStorage.getItem('tt') || 'dark';
function applyTheme(th) {
  theme = th; localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}
applyTheme(theme);

/* ── Lang dropdown ──────────────────────────────────────── */
const LM = { fr:{f:'🇫🇷',c:'FR'}, en:{f:'🇬🇧',c:'EN'}, es:{f:'🇪🇸',c:'ES'} };
let lang = localStorage.getItem('tl') || 'fr';
function applyLang(l) {
  lang = l; localStorage.setItem('tl', l);
  const m = LM[l];
  document.getElementById('cFlag').textContent = m.f;
  document.getElementById('cCode').textContent = m.c;
  document.querySelectorAll('.lang-opt').forEach(o => o.classList.toggle('on', o.dataset.l === l));
}
applyLang(lang);
const lBtn = document.getElementById('langBtn'), lDd = document.getElementById('langDd');
lBtn.addEventListener('click', e => { e.stopPropagation(); lDd.classList.toggle('open'); });
document.querySelectorAll('.lang-opt').forEach(o => {
  o.addEventListener('click', () => { applyLang(o.dataset.l); lDd.classList.remove('open'); });
});
document.addEventListener('click', () => lDd.classList.remove('open'));
document.getElementById('themeBtn').addEventListener('click', () => applyTheme(theme === 'dark' ? 'light' : 'dark'));

/* ── Sidebar ────────────────────────────────────────────── */
const sb = document.getElementById('sb');
let mini = localStorage.getItem('sb_mini') === '1';
function setSb(m) { mini = m; sb.classList.toggle('mini', m); localStorage.setItem('sb_mini', m ? '1' : '0'); }
setSb(mini);
document.getElementById('sbToggle').addEventListener('click', () => setSb(!mini));
function openSb()  { sb.classList.add('mob-open');    document.getElementById('sbo').classList.add('show'); }
function closeSb() { sb.classList.remove('mob-open'); document.getElementById('sbo').classList.remove('show'); }

/* ── Count-up ───────────────────────────────────────────── */
document.querySelectorAll('[data-count]').forEach(el => {
  const target = parseInt(el.dataset.count, 10);
  if (!target) { el.textContent = '0'; return; }
  let v = 0; const step = Math.ceil(target / 30);
  const t = setInterval(() => {
    v = Math.min(v + step, target); el.textContent = v;
    if (v >= target) clearInterval(t);
  }, 28);
});

/* Total collecté formaté */
(function() {
  const raw = <?= (float)$stats['total_collecte'] ?>;
  const el  = document.getElementById('totalCollecte');
  if (!raw) { el.textContent = '0'; return; }
  let n = 0, step = Math.ceil(raw / 40);
  const id = setInterval(() => {
    n = Math.min(n + step, raw);
    el.textContent = new Intl.NumberFormat('fr-FR').format(Math.round(n));
    if (n >= raw) clearInterval(id);
  }, 20);
})();

/* ── Synchro topbar → live search ───────────────────────── */
document.getElementById('topbarSearch').addEventListener('input', e => {
  const ls = document.getElementById('liveSearch');
  ls.value = e.target.value;
  ls.dispatchEvent(new Event('input'));
});

/* ── Auto-remplissage montant + résumé modal ────────────── */
const selTontine = document.getElementById('selTontine');
const inpMontant = document.getElementById('inpMontant');
const cotResume  = document.getElementById('cot-resume');
const resumeAmt  = document.getElementById('resumeAmount');
const resumeTon  = document.getElementById('resumeTontine');

function updateResume() {
  const opt = selTontine.options[selTontine.selectedIndex];
  const montant = parseFloat(inpMontant.value);
  if (opt.value && montant >= 1) {
    resumeAmt.textContent  = new Intl.NumberFormat('fr-FR').format(montant) + ' FCFA';
    resumeTon.textContent  = opt.dataset.nom ? '📌 ' + opt.dataset.nom : '';
    cotResume.style.display = 'block';
  } else {
    cotResume.style.display = 'none';
  }
}
selTontine.addEventListener('change', function() {
  const opt = this.options[this.selectedIndex];
  if (opt.dataset.montant) inpMontant.value = opt.dataset.montant;
  updateResume();
});
inpMontant.addEventListener('input', updateResume);

/* ── Recherche live ─────────────────────────────────────── */
const searchInput = document.getElementById('liveSearch');
const tbody       = document.getElementById('cotBody');
const emptyState  = document.getElementById('emptyState');

searchInput.addEventListener('input', function() {
  const q = this.value.toLowerCase().trim();
  const rows = tbody.querySelectorAll('tr');
  let visible = 0;
  rows.forEach(row => {
    const match = !q || row.dataset.search.includes(q);
    row.style.display = match ? '' : 'none';
    if (match) visible++;
  });
  emptyState.style.display = visible === 0 ? 'block' : 'none';
  /* Highlight */
  tbody.querySelectorAll('.membre-chip div div').forEach(el => {
    const orig = el.getAttribute('data-orig') || el.textContent;
    el.setAttribute('data-orig', orig);
    if (!q) { el.innerHTML = orig; return; }
    const rx = new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')})`, 'gi');
    el.innerHTML = orig.replace(rx, '<mark style="background:rgba(240,180,41,.4);border-radius:3px;padding:0 2px;color:var(--t1)">$1</mark>');
  });
});

/* ── Tri des colonnes ───────────────────────────────────── */
document.querySelectorAll('th.sortable').forEach(th => {
  let asc = true;
  th.addEventListener('click', () => {
    const col   = parseInt(th.dataset.col);
    const isAmt = col === 2;
    document.querySelectorAll('th.sortable').forEach(h => h.classList.remove('sorted'));
    th.classList.add('sorted');
    th.querySelector('.sort-icon').className = `fas fa-sort-${asc ? 'up' : 'down'} sort-icon`;
    const rows = Array.from(tbody.querySelectorAll('tr'));
    rows.sort((a, b) => {
      let va = isAmt ? parseFloat(a.dataset.montant) : a.dataset.date;
      let vb = isAmt ? parseFloat(b.dataset.montant) : b.dataset.date;
      return asc ? (va > vb ? 1 : -1) : (va < vb ? 1 : -1);
    });
    rows.forEach(r => tbody.appendChild(r));
    asc = !asc;
  });
});

/* ── Confirm suppression ────────────────────────────────── */
function confirmDelete(url, name, montant) {
  document.getElementById('confirm-desc').textContent =
    `Supprimer la cotisation de ${name} (${montant} FCFA) ? Cette action est irréversible.`;
  document.getElementById('confirm-yes').href = url;
  document.getElementById('confirm-overlay').classList.add('show');
}
function closeConfirm() { document.getElementById('confirm-overlay').classList.remove('show'); }
document.getElementById('confirm-overlay').addEventListener('click', function(e) { if (e.target === this) closeConfirm(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeConfirm(); });

/* ── Toast ──────────────────────────────────────────────── */
function showToast(text, type = 'success') {
  const icons = { success:'fas fa-check-circle', warning:'fas fa-triangle-exclamation' };
  const el = document.createElement('div');
  el.className = `toast-msg${type === 'warning' ? ' warn' : ''}`;
  el.innerHTML = `<i class="${icons[type]}" style="color:${type==='warning'?'var(--gold)':'var(--green)'}"></i><span>${text}</span>`;
  document.getElementById('toast-container').appendChild(el);
  setTimeout(() => { el.classList.add('out'); setTimeout(() => el.remove(), 320); }, 3500);
}
const flash = document.getElementById('php-flash');
if (flash) { showToast(flash.dataset.text, flash.dataset.type); flash.remove(); }

/* ── Raccourci Ctrl+K ───────────────────────────────────── */
document.addEventListener('keydown', e => {
  if ((e.ctrlKey || e.metaKey) && e.key === 'k') {
    e.preventDefault();
    searchInput.focus(); searchInput.select();
  }
});

/* ── Loader out ─────────────────────────────────────────── */
window.addEventListener('load', () => document.getElementById('loader').classList.add('out'));
</script>
</body>
</html>