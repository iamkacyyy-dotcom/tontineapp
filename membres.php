<?php
require_once 'db.php';
$db = getDB();
$message = '';

// AJOUTER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'ajouter') {
    $nom    = clean($_POST['nom']);
    $prenom = clean($_POST['prenom']);
    $tel    = clean($_POST['telephone']);
    $email  = clean($_POST['email']);
    $stmt   = $db->prepare("INSERT INTO membres (nom, prenom, telephone, email) VALUES (?,?,?,?)");
    $stmt->bind_param('ssss', $nom, $prenom, $tel, $email);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => "Membre $prenom $nom ajouté avec succès."];
}

// MODIFIER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'modifier') {
    $id     = (int)$_POST['id'];
    $nom    = clean($_POST['nom']);
    $prenom = clean($_POST['prenom']);
    $tel    = clean($_POST['telephone']);
    $email  = clean($_POST['email']);
    $statut = clean($_POST['statut']);
    $stmt   = $db->prepare("UPDATE membres SET nom=?, prenom=?, telephone=?, email=?, statut=? WHERE id=?");
    $stmt->bind_param('sssssi', $nom, $prenom, $tel, $email, $statut, $id);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => 'Membre mis à jour.'];
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    $id = (int)$_GET['supprimer'];
    $db->query("DELETE FROM membres WHERE id=$id");
    $message = ['type' => 'warning', 'text' => 'Membre supprimé.'];
}

// LISTE
$search  = isset($_GET['q']) ? clean($_GET['q']) : '';
$membres = $db->query("SELECT * FROM membres WHERE nom LIKE '%$search%' OR prenom LIKE '%$search%' ORDER BY nom ASC");

// Statistiques rapides
$stats = $db->query("SELECT
    COUNT(*) as total,
    SUM(statut='actif') as actifs,
    SUM(statut='inactif') as inactifs
FROM membres")->fetch_assoc();

// Notifs non lues
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

// Session
$isAdmin  = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
$userName = $_SESSION['user']['prenom'] ?? 'Admin';
$userInit = strtoupper(substr($userName, 0, 1));
$currentPage = basename($_SERVER['PHP_SELF']);

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark" data-lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Membres</title>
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
  /* membres tokens */
  --surface:  var(--bg-card);
  --panel:    var(--bg);
  --border:   var(--bdr);
  --accent:   var(--blue);
  --accent2:  var(--green);
  --danger:   var(--red);
  --warn:     var(--gold);
  --text:     var(--t1);
  --muted:    var(--t2);
  --radius:   var(--r);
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
*,*::before,*::after { box-sizing: border-box; margin: 0; padding: 0; }
html, body { height: 100%; font-family: 'Sora', sans-serif; }
body {
  background: var(--bg); color: var(--t1);
  overflow: hidden;
  transition: background var(--dur) var(--ease), color var(--dur) var(--ease);
}
a { text-decoration: none; color: inherit; }
button { font-family: 'Sora', sans-serif; }
::-webkit-scrollbar { width: 4px; height: 4px; }
::-webkit-scrollbar-thumb { background: var(--t3); border-radius: 2px; }

/* ════════════════════════════════════════
   SHELL
════════════════════════════════════════ */
.shell { display: flex; height: 100vh; overflow: hidden; }

/* ════════════════════════════════════════
   SIDEBAR
════════════════════════════════════════ */
.sidebar {
  width: var(--sb-w); min-width: var(--sb-w);
  background: var(--bg-sb);
  border-right: 1px solid var(--bdr);
  display: flex; flex-direction: column;
  height: 100vh; position: relative; z-index: 200;
  transition: width var(--dur) var(--ease), min-width var(--dur) var(--ease),
              transform var(--dur) var(--ease);
  overflow: hidden;
}
.sidebar.mini { width: var(--sb-mini); min-width: var(--sb-mini); }

/* brand */
.sb-brand {
  height: var(--top-h); display: flex; align-items: center; gap: .85rem;
  padding: 0 1.15rem; border-bottom: 1px solid var(--bdr);
  flex-shrink: 0; overflow: hidden;
}
.sb-logo {
  width: 36px; height: 36px; border-radius: 10px; flex-shrink: 0;
  background: linear-gradient(135deg, var(--gold) 0%, #f97316 100%);
  display: flex; align-items: center; justify-content: center;
  font-size: 1.1rem; box-shadow: 0 4px 16px rgba(240,180,41,.28);
}
.sb-name { overflow: hidden; transition: opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sb-name strong { display: block; font-size: .95rem; font-weight: 800; letter-spacing: -.03em; white-space: nowrap; color: var(--t1); }
.sb-name span   { display: block; font-size: .64rem; color: var(--gold); font-weight: 700; letter-spacing: .1em; text-transform: uppercase; white-space: nowrap; }
.sidebar.mini .sb-name { opacity: 0; width: 0; }

/* collapse btn */
.sb-toggle {
  position: absolute; top: calc(var(--top-h)/2); right: -13px;
  transform: translateY(-50%);
  width: 26px; height: 26px; border-radius: 50%;
  background: var(--bg-card); border: 1px solid var(--bdr-md);
  color: var(--t2); cursor: pointer; font-size: .62rem;
  display: flex; align-items: center; justify-content: center;
  transition: all var(--dur) var(--ease); z-index: 10;
  box-shadow: 0 2px 10px rgba(0,0,0,.25);
}
.sb-toggle:hover { background: var(--blue); color: #fff; border-color: var(--blue); }
.sidebar.mini .sb-toggle i { transform: rotate(180deg); }

/* scroll zone */
.sb-body { flex: 1; overflow-y: auto; overflow-x: hidden; padding: .75rem 0; }
.sb-body::-webkit-scrollbar { width: 3px; }

/* section labels */
.sb-sep {
  font-size: .6rem; font-weight: 700; letter-spacing: .1em; text-transform: uppercase;
  color: var(--t3); padding: .55rem 1.2rem .25rem; white-space: nowrap;
  transition: opacity var(--dur) var(--ease);
}
.sidebar.mini .sb-sep { opacity: 0; }

/* nav item */
.nav-link {
  display: flex; align-items: center; gap: .8rem;
  padding: .58rem 1rem; margin: .06rem .5rem;
  border-radius: var(--r-sm); color: var(--t2); font-size: .82rem; font-weight: 500;
  white-space: nowrap; overflow: hidden; position: relative;
  transition: background var(--dur) var(--ease), color var(--dur) var(--ease);
}
.nav-link:hover { background: var(--bg-hover); color: var(--t1); }
.nav-link.on { background: var(--blue-d); color: var(--blue); font-weight: 700; }
.nav-link.on::before {
  content: ''; position: absolute; left: 0; top: 22%; bottom: 22%;
  width: 3px; background: var(--blue); border-radius: 0 3px 3px 0;
}
.nav-link.adm.on { background: var(--purple-d); color: var(--purple); }
.nav-link.adm.on::before { background: var(--purple); }
.nav-link .ni {
  width: 32px; height: 32px; border-radius: 8px; flex-shrink: 0;
  display: flex; align-items: center; justify-content: center; font-size: .88rem;
  transition: background var(--dur) var(--ease);
}
.nav-link:hover .ni, .nav-link.on .ni { background: rgba(255,255,255,.07); }
[data-theme="light"] .nav-link:hover .ni,
[data-theme="light"] .nav-link.on .ni { background: rgba(0,0,0,.06); }
.nav-lbl { flex: 1; transition: opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sidebar.mini .nav-lbl { opacity: 0; width: 0; }
.sidebar.mini .nav-link { justify-content: center; padding: .58rem; margin: .06rem .68rem; }
/* badge notif */
.nb {
  background: var(--red); color: #fff; border-radius: 999px;
  font-size: .6rem; font-weight: 700; padding: .08rem .38rem; flex-shrink: 0;
  transition: opacity var(--dur) var(--ease);
}
.sidebar.mini .nb { display: none; }
/* tooltip mini */
.sidebar.mini .nav-link::after {
  content: attr(data-tip);
  position: absolute; left: calc(100% + 10px); top: 50%;
  transform: translateY(-50%);
  background: var(--bg-card); border: 1px solid var(--bdr-md);
  color: var(--t1); font-size: .74rem; font-weight: 600;
  padding: .3rem .7rem; border-radius: 7px; white-space: nowrap;
  pointer-events: none; opacity: 0;
  transition: opacity .15s var(--ease); z-index: 999;
  box-shadow: 0 6px 22px rgba(0,0,0,.3);
}
.sidebar.mini .nav-link:hover::after { opacity: 1; }

/* profile footer */
.sb-foot {
  border-top: 1px solid var(--bdr); padding: .8rem 1rem;
  display: flex; align-items: center; gap: .7rem; flex-shrink: 0; overflow: hidden;
}
.sb-av {
  width: 36px; height: 36px; border-radius: 10px; flex-shrink: 0;
  background: linear-gradient(135deg, var(--blue), var(--purple));
  display: flex; align-items: center; justify-content: center;
  font-size: .82rem; font-weight: 700; color: #fff;
}
.sb-pi { overflow: hidden; transition: opacity var(--dur) var(--ease), width var(--dur) var(--ease); }
.sb-pn { font-size: .81rem; font-weight: 700; color: var(--t1); white-space: nowrap; }
.sb-pr { font-size: .67rem; color: var(--t2); white-space: nowrap; }
.sidebar.mini .sb-pi { opacity: 0; width: 0; }
.sidebar.mini .sb-foot { justify-content: center; }

/* ════════════════════════════════════════
   MAIN
════════════════════════════════════════ */
.main { flex: 1; display: flex; flex-direction: column; overflow: hidden; min-width: 0; }

/* ════════════════════════════════════════
   TOPBAR
════════════════════════════════════════ */
.topbar {
  height: var(--top-h); min-height: var(--top-h);
  background: rgba(8,12,20,.88);
  border-bottom: 1px solid var(--bdr);
  backdrop-filter: blur(14px); -webkit-backdrop-filter: blur(14px);
  display: flex; align-items: center; gap: .7rem;
  padding: 0 1.5rem; z-index: 100; flex-shrink: 0;
}
[data-theme="light"] .topbar { background: rgba(238,242,248,.9); }
.tp-burger {
  display: none; width: 36px; height: 36px; border-radius: var(--r-sm);
  background: none; border: 1px solid var(--bdr); color: var(--t2);
  cursor: pointer; font-size: .95rem; align-items: center; justify-content: center;
  transition: all var(--dur) var(--ease);
}
.tp-burger:hover { background: var(--bg-hover); color: var(--t1); }
.breadcrumb { display: flex; align-items: center; gap: .4rem; font-size: .78rem; color: var(--t2); flex-shrink: 0; }
.breadcrumb .cur { color: var(--t1); font-weight: 700; }
.breadcrumb .sep { color: var(--t3); }

/* search */
.tp-search { flex: 1; max-width: 320px; margin: 0 auto; position: relative; }
.tp-search input {
  width: 100%; background: var(--bg-input); border: 1px solid var(--bdr);
  color: var(--t1); border-radius: 999px; padding: .4rem 1rem .4rem 2.3rem;
  font-size: .79rem; font-family: 'Sora', sans-serif; outline: none;
  transition: border-color .2s, box-shadow .2s;
}
.tp-search input::placeholder { color: var(--t3); }
.tp-search input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.tp-search .si { position: absolute; left: .8rem; top: 50%; transform: translateY(-50%); color: var(--t3); font-size: .76rem; pointer-events: none; }

/* right controls */
.tp-right { display: flex; align-items: center; gap: .45rem; margin-left: auto; }
.icon-btn {
  width: 36px; height: 36px; border-radius: var(--r-sm);
  background: none; border: 1px solid var(--bdr);
  color: var(--t2); cursor: pointer; font-size: .88rem;
  display: flex; align-items: center; justify-content: center;
  position: relative; transition: all var(--dur) var(--ease);
}
.icon-btn:hover { background: var(--bg-hover); color: var(--t1); border-color: var(--bdr-md); }
.ndot {
  position: absolute; top: 5px; right: 5px;
  width: 7px; height: 7px; border-radius: 50%;
  background: var(--red); border: 2px solid var(--bg);
  animation: ndot-pulse 2s ease infinite;
}
@keyframes ndot-pulse { 0%,100% { box-shadow: 0 0 0 0 rgba(239,68,68,.4); } 50% { box-shadow: 0 0 0 4px rgba(239,68,68,0); } }

/* lang */
.lang-wrap { position: relative; }
.lang-btn {
  display: flex; align-items: center; gap: .3rem;
  background: none; border: 1px solid var(--bdr); color: var(--t2);
  border-radius: var(--r-sm); padding: 0 .7rem; height: 36px;
  font-size: .75rem; font-weight: 700; cursor: pointer;
  transition: all var(--dur) var(--ease);
}
.lang-btn:hover { background: var(--bg-hover); color: var(--t1); border-color: var(--bdr-md); }
.lang-dd {
  position: absolute; top: calc(100% + .45rem); right: 0;
  background: var(--bg-card); border: 1px solid var(--bdr-md);
  border-radius: var(--r); min-width: 145px; overflow: hidden;
  box-shadow: 0 18px 52px rgba(0,0,0,.4);
  opacity: 0; visibility: hidden; transform: translateY(-5px);
  transition: all .2s var(--ease); z-index: 999;
}
.lang-dd.open { opacity: 1; visibility: visible; transform: translateY(0); }
.lang-opt {
  display: flex; align-items: center; gap: .6rem; padding: .58rem 1rem;
  font-size: .79rem; font-weight: 500; cursor: pointer; color: var(--t2);
  transition: background var(--dur) var(--ease), color var(--dur) var(--ease);
}
.lang-opt:hover { background: var(--bg-hover); color: var(--t1); }
.lang-opt.on { color: var(--blue); font-weight: 700; }

/* user chip */
.user-chip {
  display: flex; align-items: center; gap: .5rem;
  background: var(--bg-input); border: 1px solid var(--bdr);
  border-radius: 999px; padding: .25rem .7rem .25rem .25rem;
  cursor: pointer; transition: border-color var(--dur) var(--ease);
}
.user-chip:hover { border-color: var(--bdr-md); }
.chip-av {
  width: 27px; height: 27px; border-radius: 50%;
  background: linear-gradient(135deg, var(--blue), var(--purple));
  display: flex; align-items: center; justify-content: center;
  font-size: .68rem; font-weight: 700; color: #fff; flex-shrink: 0;
}
.chip-name { font-size: .76rem; font-weight: 700; color: var(--t1); }

/* ════════════════════════════════════════
   PAGE
════════════════════════════════════════ */
.page {
  flex: 1; overflow-y: auto; padding: 1.6rem 1.6rem 2.5rem;
  scroll-behavior: smooth;
}
.page::-webkit-scrollbar { width: 4px; }
.page::-webkit-scrollbar-thumb { background: var(--t3); border-radius: 2px; }

/* ════════════════════════════════════════
   MEMBRES — STYLES SPÉCIFIQUES
════════════════════════════════════════ */

/* heading */
.membres-header {
  display: flex; align-items: center; justify-content: space-between;
  flex-wrap: wrap; gap: 1rem; margin-bottom: 1.6rem;
  animation: fsd .45s var(--ease) both;
}
.page-title {
  font-size: clamp(1.3rem, 2.4vw, 1.65rem);
  font-weight: 800; letter-spacing: -.04em; color: var(--t1);
  display: flex; align-items: center; gap: .55rem;
}
.page-subtitle { color: var(--t2); font-size: .82rem; margin-top: .25rem; }

/* stats strip */
.stats-strip {
  display: grid; grid-template-columns: repeat(auto-fit, minmax(155px, 1fr));
  gap: .85rem; margin-bottom: 1.4rem;
}
.m-stat-card {
  background: var(--bg-card); border: 1px solid var(--bdr);
  border-radius: var(--r); padding: 1.1rem 1.25rem;
  display: flex; align-items: center; gap: .85rem;
  transition: transform var(--dur) var(--ease), box-shadow var(--dur) var(--ease),
              border-color var(--dur) var(--ease);
  animation: fu .4s var(--ease) both;
}
.m-stat-card:nth-child(2) { animation-delay: .07s; }
.m-stat-card:nth-child(3) { animation-delay: .14s; }
.m-stat-card:hover { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(0,0,0,.2); border-color: var(--bdr-md); }
.m-stat-ico {
  width: 42px; height: 42px; border-radius: 10px;
  display: flex; align-items: center; justify-content: center;
  font-size: .95rem; flex-shrink: 0;
}
.m-stat-ico.total   { background: var(--blue-d);  color: var(--blue);  }
.m-stat-ico.actif   { background: var(--green-d); color: var(--green); }
.m-stat-ico.inactif { background: var(--gold-d);  color: var(--gold);  }
.m-stat-val {
  font-family: 'JetBrains Mono', monospace;
  font-size: 1.6rem; font-weight: 700; line-height: 1; color: var(--t1);
}
.m-stat-lbl { font-size: .75rem; color: var(--t2); margin-top: .15rem; }

/* search bar */
.m-search-wrap {
  position: relative; max-width: 340px; margin-bottom: 1.1rem;
}
.m-search-wrap .s-icon {
  position: absolute; left: .9rem; top: 50%; transform: translateY(-50%);
  color: var(--t3); pointer-events: none; font-size: .8rem;
}
.m-search-wrap input {
  width: 100%; padding: .5rem 2.5rem .5rem 2.35rem;
  border: 1px solid var(--bdr); border-radius: 999px;
  background: var(--bg-input); font-family: 'Sora', sans-serif;
  font-size: .82rem; color: var(--t1); outline: none;
  transition: border-color .2s, box-shadow .2s;
}
.m-search-wrap input::placeholder { color: var(--t3); }
.m-search-wrap input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.m-search-wrap .clr {
  position: absolute; right: .8rem; top: 50%; transform: translateY(-50%);
  background: none; border: none; color: var(--t3); cursor: pointer;
  font-size: .78rem; display: none; padding: 2px 5px; border-radius: 50%;
  transition: color var(--dur) var(--ease);
}
.m-search-wrap .clr:hover { color: var(--red); }
.m-search-wrap input:not(:placeholder-shown) ~ .clr { display: block; }

/* table card */
.tbl-card-m {
  background: var(--bg-card); border: 1px solid var(--bdr);
  border-radius: var(--r); overflow: hidden;
  animation: fu .45s .18s var(--ease) both;
}
.tbl-head-bar {
  display: flex; align-items: center; justify-content: space-between;
  flex-wrap: wrap; gap: .6rem;
  padding: .9rem 1.2rem; border-bottom: 1px solid var(--bdr);
}
.tbl-head-title {
  display: flex; align-items: center; gap: .5rem;
  font-size: .84rem; font-weight: 700; color: var(--t1);
}
.tbl-cico { width: 28px; height: 28px; border-radius: 7px; display: flex; align-items: center; justify-content: center; font-size: .76rem; }

.mtbl { width: 100%; border-collapse: collapse; font-size: .82rem; }
.mtbl thead tr { background: rgba(255,255,255,.025); }
[data-theme="light"] .mtbl thead tr { background: rgba(0,0,0,.025); }
.mtbl th {
  padding: .7rem 1rem; text-align: left; color: var(--t3);
  font-weight: 700; font-size: .67rem; letter-spacing: .08em;
  text-transform: uppercase; border-bottom: 1px solid var(--bdr); white-space: nowrap;
}
.mtbl td {
  padding: .82rem 1rem; border-bottom: 1px solid rgba(255,255,255,.033);
  color: var(--t1); vertical-align: middle;
}
[data-theme="light"] .mtbl td { border-bottom-color: rgba(0,0,0,.04); }
.mtbl tbody tr {
  opacity: 0; transform: translateX(-5px);
  transition: opacity .3s var(--ease), transform .3s var(--ease), background .2s;
}
.mtbl tbody tr.in { opacity: 1; transform: translateX(0); }
.mtbl tbody tr:hover { background: var(--bg-hover); }
.mtbl tbody tr:last-child td { border-bottom: none; }

/* avatar chip */
.membre-chip { display: flex; align-items: center; gap: .65rem; }
.av {
  width: 34px; height: 34px; border-radius: 50%;
  display: flex; align-items: center; justify-content: center;
  font-size: .75rem; font-weight: 700; color: #fff; flex-shrink: 0;
}
.av-0 { background: linear-gradient(135deg,#667eea,#764ba2); }
.av-1 { background: linear-gradient(135deg,#f7971e,#ffd200); }
.av-2 { background: linear-gradient(135deg,#00c896,#00a878); }
.av-3 { background: linear-gradient(135deg,#f953c6,#b91d73); }
.av-4 { background: linear-gradient(135deg,#1a6cff,#0050d8); }
.av-5 { background: linear-gradient(135deg,#ff6b6b,#ee0979); }
.av-6 { background: linear-gradient(135deg,#43e97b,#38f9d7); }
.av-7 { background: linear-gradient(135deg,#fa709a,#fee140); }
.m-name { font-weight: 600; font-size: .83rem; }
.m-id   { font-size: .72rem; color: var(--t2); }

/* badges statut */
.bdg-statut {
  display: inline-flex; align-items: center; gap: .32rem;
  padding: .22rem .62rem; border-radius: 999px;
  font-size: .7rem; font-weight: 700; letter-spacing: .03em;
}
.bdg-statut::before {
  content: ''; width: 6px; height: 6px; border-radius: 50%; background: currentColor;
  animation: blink 1.6s ease infinite;
}
@keyframes blink { 0%,100% { opacity: 1; } 50% { opacity: .3; } }
.bdg-actif   { background: var(--green-d); color: var(--green); }
.bdg-inactif { background: var(--gold-d);  color: var(--gold);  }

/* action buttons */
.btn-act {
  width: 30px; height: 30px; border-radius: 7px;
  border: 1px solid var(--bdr); background: none;
  display: inline-flex; align-items: center; justify-content: center;
  cursor: pointer; font-size: .76rem; color: var(--t2);
  transition: all var(--dur) var(--ease); text-decoration: none;
}
.btn-act.edit:hover { border-color: var(--blue); color: var(--blue); background: var(--blue-d); }
.btn-act.del:hover  { border-color: var(--red);  color: var(--red);  background: var(--red-d);  }

/* primary button */
.btn-prim {
  display: inline-flex; align-items: center; gap: .42rem;
  padding: .52rem 1.2rem; background: var(--blue); color: #fff;
  border: none; border-radius: 999px; font-family: 'Sora', sans-serif;
  font-weight: 700; font-size: .8rem; cursor: pointer;
  transition: all .2s var(--ease); box-shadow: 0 4px 14px rgba(59,130,246,.35);
  white-space: nowrap;
}
.btn-prim:hover { background: #2563eb; transform: translateY(-2px); box-shadow: 0 8px 24px rgba(59,130,246,.45); color: #fff; }

/* empty state */
.empty-st { padding: 3rem 1rem; text-align: center; color: var(--t3); font-size: .85rem; }
.empty-st i { display: block; font-size: 1.6rem; margin-bottom: .6rem; opacity: .45; }

/* modal override */
.modal-content { border-radius: var(--r); border: none; box-shadow: 0 24px 60px rgba(0,0,0,.45); overflow: hidden; }
.modal-header { background: var(--bg-sb); color: var(--t1); padding: 1rem 1.3rem; border-bottom: 1px solid var(--bdr); }
.modal-title  { font-weight: 800; font-size: .95rem; }
.modal-header .btn-close { filter: invert(1); opacity: .6; }
.modal-body   { background: var(--bg-card); padding: 1.3rem; }
.modal-footer { background: var(--bg-input); border-top: 1px solid var(--bdr); padding: .8rem 1.3rem; }
.form-label   { font-size: .74rem; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; color: var(--t2); margin-bottom: .3rem; }
.form-control, .form-select {
  border: 1px solid var(--bdr); border-radius: 9px; font-family: 'Sora', sans-serif;
  font-size: .84rem; background: var(--bg-input); color: var(--t1); padding: .5rem .85rem;
  transition: border-color .2s, box-shadow .2s;
}
.form-control:focus, .form-select:focus {
  border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12);
  background: var(--bg-input); color: var(--t1); outline: none;
}
.form-select option { background: var(--bg-card); color: var(--t1); }

/* cancel button */
.btn-cancel-m {
  padding: .48rem 1.1rem; border-radius: 999px;
  border: 1px solid var(--bdr); background: none; color: var(--t2);
  font-family: 'Sora', sans-serif; font-size: .8rem; cursor: pointer;
  transition: all var(--dur) var(--ease);
}
.btn-cancel-m:hover { border-color: var(--bdr-md); color: var(--t1); }

/* toast */
#toast-container {
  position: fixed; bottom: 1.5rem; right: 1.5rem;
  z-index: 9999; display: flex; flex-direction: column; gap: .5rem;
}
.toast-msg {
  display: flex; align-items: center; gap: .7rem;
  padding: .8rem 1.2rem; background: var(--bg-card);
  border: 1px solid var(--bdr-md); color: var(--t1);
  border-radius: var(--r); font-size: .83rem;
  box-shadow: 0 18px 48px rgba(0,0,0,.4); min-width: 240px;
  animation: toastIn .35s cubic-bezier(.34,1.56,.64,1) both;
  border-left: 3px solid var(--green);
}
.toast-msg.warn { border-left-color: var(--gold); }
.toast-msg.out  { animation: toastOut .3s ease forwards; }
@keyframes toastIn  { from { opacity:0; transform: translateX(28px) scale(.92); } to { opacity:1; transform: none; } }
@keyframes toastOut { to   { opacity:0; transform: translateX(28px) scale(.92); } }

/* confirm overlay */
#confirm-overlay {
  position: fixed; inset: 0; background: rgba(0,0,0,.6);
  backdrop-filter: blur(6px); z-index: 10000;
  display: none; place-items: center;
}
#confirm-overlay.show { display: grid; }
#confirm-box {
  background: var(--bg-card); border: 1px solid var(--bdr-md);
  border-radius: var(--r); padding: 2rem; max-width: 340px; width: 90%;
  box-shadow: 0 24px 60px rgba(0,0,0,.5);
  animation: scaleIn .3s cubic-bezier(.34,1.56,.64,1);
  text-align: center;
}
.confirm-icon {
  width: 52px; height: 52px; border-radius: 50%;
  background: var(--red-d); color: var(--red); font-size: 1.3rem;
  display: flex; align-items: center; justify-content: center;
  margin: 0 auto 1rem;
}
#confirm-box h6 { font-weight: 800; font-size: 1rem; margin-bottom: .35rem; color: var(--t1); }
#confirm-box p  { font-size: .83rem; color: var(--t2); margin-bottom: 1.3rem; }
#confirm-box .confirm-actions { display: flex; gap: .6rem; justify-content: center; }
.btn-confirm-del {
  padding: .5rem 1.15rem; border-radius: 999px;
  border: none; background: var(--red); color: #fff;
  font-family: 'Sora', sans-serif; font-size: .8rem; font-weight: 700; cursor: pointer;
  box-shadow: 0 4px 12px rgba(239,68,68,.4);
  transition: all var(--dur) var(--ease); text-decoration: none;
}
.btn-confirm-del:hover { background: #dc2626; transform: translateY(-1px); color: #fff; }

/* mobile sidebar overlay */
.sb-overlay { display: none; position: fixed; inset: 0; z-index: 150; background: rgba(0,0,0,.55); backdrop-filter: blur(3px); }
.sb-overlay.show { display: block; }

/* loader */
#loader {
  position: fixed; inset: 0; z-index: 9999; background: var(--bg);
  display: flex; align-items: center; justify-content: center;
  transition: opacity .4s var(--ease), visibility .4s var(--ease);
}
#loader.out { opacity: 0; visibility: hidden; pointer-events: none; }
.lr { width: 44px; height: 44px; border: 3px solid var(--bdr); border-top-color: var(--gold); border-radius: 50%; animation: spin .7s linear infinite; }

/* keyframes */
@keyframes fsd { from { opacity:0; transform: translateY(-12px); } to { opacity:1; transform: none; } }
@keyframes fu  { from { opacity:0; transform: translateY(14px); }  to { opacity:1; transform: none; } }
@keyframes spin { to { transform: rotate(360deg); } }
@keyframes scaleIn { from { opacity:0; transform: scale(.85); } to { opacity:1; transform: none; } }

/* responsive */
@media (max-width: 900px) {
  .sidebar { position: fixed; left: 0; top: 0; transform: translateX(-100%); }
  .sidebar.mob-open { transform: translateX(0); }
  .tp-burger { display: flex; }
  .tp-search { max-width: 190px; }
  .page { padding: 1.1rem .9rem 2rem; }
}
@media (max-width: 700px) {
  .mtbl thead th:nth-child(4), .mtbl tbody td:nth-child(4),
  .mtbl thead th:nth-child(5), .mtbl tbody td:nth-child(5) { display: none; }
  .stats-strip { grid-template-columns: repeat(3,1fr); }
}
@media (max-width: 480px) {
  .mtbl thead th:nth-child(3), .mtbl tbody td:nth-child(3) { display: none; }
  .tp-search { display: none; }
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
    <a href="membres.php"     class="nav-link on" data-tip="Membres">
      <div class="ni"><i class="fas fa-users"></i></div>
      <span class="nav-lbl">Membres</span>
    </a>
    <a href="tontines.php"    class="nav-link"    data-tip="Tontines">
      <div class="ni"><i class="fas fa-piggy-bank"></i></div>
      <span class="nav-lbl">Tontines</span>
    </a>
    <a href="cotisations.php" class="nav-link"    data-tip="Cotisations">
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
      <?php if ($nbNotifs > 0): ?><span class="nb"><?= $nbNotifs ?></span><?php endif ?>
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
    <a href="parametres.php"  class="nav-link adm" data-tip="Paramètres">
      <div class="ni"><i class="fas fa-sliders"></i></div>
      <span class="nav-lbl">Paramètres</span>
    </a>
    <?php endif ?>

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
      <span class="cur">Membres</span>
    </nav>

    <div class="tp-search">
      <i class="fas fa-search si"></i>
      <input type="text" id="topbarSearch" placeholder="Rechercher…">
    </div>

    <div class="tp-right">
      <button class="icon-btn" title="Notifications">
        <i class="fas fa-bell"></i>
        <?php if ($nbNotifs > 0): ?><span class="ndot"></span><?php endif ?>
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

    <!-- Flash PHP → toast JS -->
    <?php if ($message): ?>
    <div id="php-flash" data-type="<?= $message['type'] ?>" data-text="<?= h($message['text']) ?>" style="display:none"></div>
    <?php endif ?>

    <!-- Heading -->
    <div class="membres-header">
      <div>
        <div class="page-title">
          <i class="fas fa-users" style="color:var(--blue)"></i>
          Membres
        </div>
        <div class="page-subtitle">Gérer les membres de vos tontines</div>
      </div>
      <button class="btn-prim" data-bs-toggle="modal" data-bs-target="#modalAjout">
        <i class="fas fa-plus"></i> Ajouter un membre
      </button>
    </div>

    <!-- Stats strip -->
    <div class="stats-strip">
      <div class="m-stat-card">
        <div class="m-stat-ico total"><i class="fas fa-users"></i></div>
        <div>
          <div class="m-stat-val" data-count="<?= (int)$stats['total'] ?>">0</div>
          <div class="m-stat-lbl">Total membres</div>
        </div>
      </div>
      <div class="m-stat-card">
        <div class="m-stat-ico actif"><i class="fas fa-check-circle"></i></div>
        <div>
          <div class="m-stat-val" data-count="<?= (int)$stats['actifs'] ?>">0</div>
          <div class="m-stat-lbl">Actifs</div>
        </div>
      </div>
      <div class="m-stat-card">
        <div class="m-stat-ico inactif"><i class="fas fa-pause-circle"></i></div>
        <div>
          <div class="m-stat-val" data-count="<?= (int)$stats['inactifs'] ?>">0</div>
          <div class="m-stat-lbl">Inactifs</div>
        </div>
      </div>
    </div>

    <!-- Search -->
    <div class="m-search-wrap">
      <i class="fas fa-search s-icon"></i>
      <input type="text" id="liveSearch" placeholder="Rechercher un membre… (Ctrl+K)" autocomplete="off">
      <button class="clr" id="clearSearch" title="Effacer"><i class="fas fa-times"></i></button>
    </div>

    <!-- Table -->
    <div class="tbl-card-m">
      <div class="tbl-head-bar">
        <div class="tbl-head-title">
          <div class="tbl-cico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-list"></i></div>
          Liste des membres
        </div>
      </div>
      <div style="overflow-x:auto">
        <table class="mtbl">
          <thead>
            <tr>
              <th>#</th>
              <th>Membre</th>
              <th>Téléphone</th>
              <th>Email</th>
              <th>Inscription</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="membresBody">
          <?php
          $membres->data_seek(0);
          while ($m = $membres->fetch_assoc()):
            $ini = strtoupper(mb_substr($m['prenom'],0,1) . mb_substr($m['nom'],0,1));
            $avC = 'av-' . ($m['id'] % 8);
          ?>
            <tr data-nom="<?= strtolower(h($m['prenom']).' '.h($m['nom'])) ?>">
              <td style="color:var(--t3);font-size:.78rem"><?= $m['id'] ?></td>
              <td>
                <div class="membre-chip">
                  <div class="av <?= $avC ?>"><?= $ini ?></div>
                  <div>
                    <div class="m-name"><?= h($m['prenom']).' '.h($m['nom']) ?></div>
                    <div class="m-id">#<?= $m['id'] ?></div>
                  </div>
                </div>
              </td>
              <td style="color:var(--t2)"><?= $m['telephone'] ? h($m['telephone']) : '<span style="color:var(--t3)">—</span>' ?></td>
              <td style="font-size:.78rem;color:var(--t2)"><?= $m['email'] ? h($m['email']) : '<span style="color:var(--t3)">—</span>' ?></td>
              <td style="color:var(--t2);font-size:.78rem;font-family:'JetBrains Mono',monospace"><?= date('d/m/Y', strtotime($m['date_inscription'])) ?></td>
              <td>
                <span class="bdg-statut bdg-<?= $m['statut'] ?>"><?= ucfirst($m['statut']) ?></span>
              </td>
              <td>
                <div style="display:flex;gap:.35rem">
                  <button class="btn-act edit"
                    onclick="remplirModif(<?= h(json_encode($m)) ?>)"
                    data-bs-toggle="modal" data-bs-target="#modalModif"
                    title="Modifier">
                    <i class="fas fa-pen"></i>
                  </button>
                  <a href="#" class="btn-act del"
                    onclick="confirmDelete(<?= $m['id'] ?>, '<?= h($m['prenom'].' '.$m['nom']) ?>'); return false;"
                    title="Supprimer">
                    <i class="fas fa-trash"></i>
                  </a>
                </div>
              </td>
            </tr>
          <?php endwhile ?>
          </tbody>
        </table>
      </div>
      <div class="empty-st" id="emptyState" style="display:none">
        <i class="fas fa-user-slash"></i>
        Aucun membre trouvé pour cette recherche.
      </div>
    </div>

  </main>
</div><!-- /main -->
</div><!-- /shell -->

<!-- ══ MODAL AJOUT ══ -->
<div class="modal fade" id="modalAjout" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <form method="POST">
    <input type="hidden" name="action" value="ajouter">
    <div class="modal-header">
      <h5 class="modal-title"><i class="fas fa-user-plus me-2" style="color:var(--blue)"></i>Nouveau membre</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body row g-3">
      <div class="col-6"><label class="form-label">Nom *</label><input type="text" name="nom" class="form-control" required placeholder="Nom de famille"></div>
      <div class="col-6"><label class="form-label">Prénom *</label><input type="text" name="prenom" class="form-control" required placeholder="Prénom"></div>
      <div class="col-6"><label class="form-label">Téléphone</label><input type="text" name="telephone" class="form-control" placeholder="+237 6XX XXX XXX"></div>
      <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" class="form-control" placeholder="exemple@mail.com"></div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-cancel-m" data-bs-dismiss="modal">Annuler</button>
      <button type="submit" class="btn-prim"><i class="fas fa-save"></i> Enregistrer</button>
    </div>
    </form>
  </div></div>
</div>

<!-- ══ MODAL MODIFICATION ══ -->
<div class="modal fade" id="modalModif" tabindex="-1">
  <div class="modal-dialog"><div class="modal-content">
    <form method="POST">
    <input type="hidden" name="action" value="modifier">
    <input type="hidden" name="id" id="modif_id">
    <div class="modal-header">
      <h5 class="modal-title"><i class="fas fa-edit me-2" style="color:var(--gold)"></i>Modifier le membre</h5>
      <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body row g-3">
      <div class="col-6"><label class="form-label">Nom</label><input type="text" name="nom" id="modif_nom" class="form-control" required></div>
      <div class="col-6"><label class="form-label">Prénom</label><input type="text" name="prenom" id="modif_prenom" class="form-control" required></div>
      <div class="col-6"><label class="form-label">Téléphone</label><input type="text" name="telephone" id="modif_tel" class="form-control"></div>
      <div class="col-6"><label class="form-label">Email</label><input type="email" name="email" id="modif_email" class="form-control"></div>
      <div class="col-12">
        <label class="form-label">Statut</label>
        <select name="statut" id="modif_statut" class="form-select">
          <option value="actif">✅ Actif</option>
          <option value="inactif">⏸ Inactif</option>
        </select>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="btn-cancel-m" data-bs-dismiss="modal">Annuler</button>
      <button type="submit" class="btn-prim"><i class="fas fa-save"></i> Mettre à jour</button>
    </div>
    </form>
  </div></div>
</div>

<!-- ══ CONFIRM SUPPRESSION ══ -->
<div id="confirm-overlay">
  <div id="confirm-box">
    <div class="confirm-icon"><i class="fas fa-trash"></i></div>
    <h6>Supprimer ce membre ?</h6>
    <p id="confirm-name">Cette action est irréversible.</p>
    <div class="confirm-actions">
      <button class="btn-cancel-m" onclick="closeConfirm()">Annuler</button>
      <a href="#" id="confirm-yes" class="btn-confirm-del"><i class="fas fa-trash me-1"></i>Supprimer</a>
    </div>
  </div>
</div>

<!-- ══ TOASTS ══ -->
<div id="toast-container"></div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
/* ── Theme ─────────────────────────────────────────────── */
let theme = localStorage.getItem('tt') || 'dark';
function applyTheme(th) {
  theme = th;
  localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}
applyTheme(theme);

/* ── Lang dropdown ─────────────────────────────────────── */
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

/* ── Live search ────────────────────────────────────────── */
const lsInput = document.getElementById('liveSearch');
const rows     = document.querySelectorAll('#membresBody tr');
const emptyEl  = document.getElementById('emptyState');

// Sync topbar search → table search
document.getElementById('topbarSearch').addEventListener('input', e => {
  lsInput.value = e.target.value;
  filterTable(e.target.value);
});

function filterTable(q) {
  q = q.toLowerCase().trim();
  let vis = 0;
  rows.forEach(r => {
    const show = !q || (r.dataset.nom || '').includes(q);
    r.style.display = show ? '' : 'none';
    if (show) vis++;
  });
  emptyEl.style.display = vis === 0 ? 'block' : 'none';
  // highlight
  document.querySelectorAll('#membresBody .m-name').forEach(el => {
    const orig = el.textContent;
    if (!q) { el.innerHTML = orig; return; }
    const re = new RegExp(`(${q.replace(/[.*+?^${}()|[\]\\]/g,'\\$&')})`, 'gi');
    el.innerHTML = orig.replace(re, '<mark style="background:rgba(240,180,41,.4);border-radius:3px;padding:0 2px;color:var(--t1)">$1</mark>');
  });
}
lsInput.addEventListener('input', e => filterTable(e.target.value));
document.getElementById('clearSearch').addEventListener('click', () => { lsInput.value=''; filterTable(''); lsInput.focus(); });
document.addEventListener('keydown', e => { if ((e.ctrlKey||e.metaKey) && e.key==='k') { e.preventDefault(); lsInput.focus(); lsInput.select(); } });

/* ── Staggered rows ─────────────────────────────────────── */
document.querySelectorAll('#membresBody tr').forEach((r, i) => setTimeout(() => r.classList.add('in'), 80 + i * 45));

/* ── Toast ──────────────────────────────────────────────── */
function showToast(text, type='success') {
  const c = document.getElementById('toast-container');
  const t = document.createElement('div');
  t.className = `toast-msg${type==='warning'?' warn':''}`;
  const ico = type==='warning' ? 'fa-triangle-exclamation' : 'fa-check-circle';
  t.innerHTML = `<i class="fas ${ico}" style="color:${type==='warning'?'var(--gold)':'var(--green)'}"></i><span>${text}</span>`;
  c.appendChild(t);
  setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 320); }, 3500);
}
const flash = document.getElementById('php-flash');
if (flash) { showToast(flash.dataset.text, flash.dataset.type); }

/* ── Confirm delete ─────────────────────────────────────── */
function confirmDelete(id, name) {
  document.getElementById('confirm-name').textContent = `Supprimer « ${name} » ? Cette action est irréversible.`;
  document.getElementById('confirm-yes').href = `?supprimer=${id}`;
  document.getElementById('confirm-overlay').classList.add('show');
}
function closeConfirm() { document.getElementById('confirm-overlay').classList.remove('show'); }
document.getElementById('confirm-overlay').addEventListener('click', function(e) { if(e.target===this) closeConfirm(); });
document.addEventListener('keydown', e => { if(e.key==='Escape') closeConfirm(); });

/* ── Fill edit modal ────────────────────────────────────── */
function remplirModif(m) {
  document.getElementById('modif_id').value     = m.id;
  document.getElementById('modif_nom').value    = m.nom;
  document.getElementById('modif_prenom').value = m.prenom;
  document.getElementById('modif_tel').value    = m.telephone;
  document.getElementById('modif_email').value  = m.email;
  document.getElementById('modif_statut').value = m.statut;
}

/* ── Loader out ─────────────────────────────────────────── */
window.addEventListener('load', () => document.getElementById('loader').classList.add('out'));
</script>
</body>
</html>