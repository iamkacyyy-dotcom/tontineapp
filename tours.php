<?php
require_once 'db.php';
require_once 'header.php'; // ou ton fichier de fonctions utilitaires
$pageTitle = 'Tours de paiement';
$db = getDB();
$message = '';

// ── Session ──────────────────────────────────────────────────
$isAdmin  = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
$userName = $_SESSION['user']['prenom'] ?? 'Admin';
$userEmail= $_SESSION['user']['email']  ?? 'admin@tontineapp.cm';
$userRole = $isAdmin ? 'Administrateur' : 'Membre';
$userInit = strtoupper(substr($userName, 0, 1));

// ── Notifs non lues ───────────────────────────────────────────
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }

// PLANIFIER UN TOUR
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'ajouter') {
    $tontine_id  = (int)$_POST['tontine_id'];
    $membre_id   = (int)$_POST['membre_id'];
    $numero      = (int)$_POST['numero_tour'];
    $date_prevue = clean($_POST['date_prevue']);
    $stmt = $db->prepare("INSERT INTO tours (tontine_id, membre_id, numero_tour, date_prevue) VALUES (?,?,?,?)");
    $stmt->bind_param('iiis', $tontine_id, $membre_id, $numero, $date_prevue);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => 'Tour planifié avec succès.'];
}

// MARQUER COMME EFFECTUÉ
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $_POST['action'] === 'effectuer') {
    $id          = (int)$_POST['id'];
    $date_reelle = clean($_POST['date_reelle']);
    $montant     = (float)$_POST['montant_recu'];
    $stmt = $db->prepare("UPDATE tours SET statut='effectue', date_reelle=?, montant_recu=? WHERE id=?");
    $stmt->bind_param('sdi', $date_reelle, $montant, $id);
    $stmt->execute();
    $message = ['type' => 'success', 'text' => 'Tour marqué comme effectué.'];
}

// SUPPRIMER
if (isset($_GET['supprimer'])) {
    $db->query("DELETE FROM tours WHERE id=" . (int)$_GET['supprimer']);
    $message = ['type' => 'warning', 'text' => 'Tour supprimé.'];
}

// FILTRE par tontine
$filtTontine = isset($_GET['tontine']) ? (int)$_GET['tontine'] : 0;
$where = $filtTontine ? "WHERE t.tontine_id = $filtTontine" : '';

$tours = $db->query("
    SELECT t.*, m.nom, m.prenom, ton.nom as tontine_nom, ton.montant_cotisation
    FROM tours t
    JOIN membres m ON t.membre_id = m.id
    JOIN tontines ton ON t.tontine_id = ton.id
    $where ORDER BY ton.nom, t.numero_tour ASC
");

$tontines = $db->query("SELECT id, nom FROM tontines WHERE statut='active' ORDER BY nom");
$membres  = $db->query("SELECT id, nom, prenom FROM membres WHERE statut='actif' ORDER BY nom");

$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark" data-lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Tours de paiement</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&family=Playfair+Display:wght@600;700&family=DM+Sans:wght@300;400;500;600&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   TOKENS — identiques au dashboard
════════════════════════════════════════ */
:root {
  --sb-w:      258px;
  --sb-mini:    66px;
  --top-h:      62px;
  /* dark */
  --bg:         #080c14;
  --bg-sb:      #0c1220;
  --bg-sb-sec:  rgba(255,255,255,.032);
  --bg-card:    #101828;
  --bg-input:   #141f31;
  --bg-hover:   rgba(255,255,255,.042);
  --bdr:        rgba(255,255,255,.072);
  --bdr-md:     rgba(255,255,255,.13);
  --sb-text:    #8b9cb5;
  --sb-text-on: #f1f5f9;
  --sb-sep:     #2e3e54;
  /* accents */
  --gold:       #f0b429;  --gold-d:  rgba(240,180,41,.14);
  --blue:       #3b82f6;  --blue-d:  rgba(59,130,246,.14);
  --green:      #10b981;  --green-d: rgba(16,185,129,.14);
  --red:        #ef4444;  --red-d:   rgba(239,68,68,.14);
  --purple:     #a78bfa;  --purple-d:rgba(167,139,250,.14);
  --cyan:       #22d3ee;  --cyan-d:  rgba(34,211,238,.14);
  /* text */
  --t1:#f1f5f9; --t2:#8b9cb5; --t3:#4b5e78;
  /* misc */
  --r:12px; --r-sm:8px;
  --ease:cubic-bezier(.4,0,.2,1);
  --dur:.26s;
  /* Tours — earth palette */
  --gold-deep:    #C8860A;
  --gold-main:    #E9A825;
  --gold-light:   #F5C842;
  --gold-pale:    rgba(240,180,41,.08);
  --earth:        #8B5A2B;
  --earth-soft:   #A0522D;
  --smoke:        rgba(255,255,255,.04);
  --muted:        #8b9cb5;
  --success:      #10b981;
  --success-bg:   rgba(16,185,129,.12);
  --danger:       #ef4444;
  --danger-bg:    rgba(239,68,68,.1);
  --warn-bg:      rgba(240,180,41,.1);
}

/* ── LIGHT THEME ── */
[data-theme="light"] {
  --bg:#eef2f8;
  --bg-sb:#ffffff;
  --bg-sb-sec:rgba(0,0,0,.028);
  --bg-card:#ffffff;
  --bg-input:#f3f6fb;
  --bg-hover:rgba(0,0,0,.038);
  --bdr:rgba(0,0,0,.09);
  --bdr-md:rgba(0,0,0,.15);
  --sb-text:    #64748b;
  --sb-text-on: #0f172a;
  --sb-sep:     #e2e8f0;
  --t1:#0f172a; --t2:#475569; --t3:#94a3b8;
  --gold-d:rgba(240,180,41,.11); --blue-d:rgba(59,130,246,.1);
  --green-d:rgba(16,185,129,.1); --red-d:rgba(239,68,68,.1);
  --purple-d:rgba(167,139,250,.11); --cyan-d:rgba(34,211,238,.1);
  --gold-pale:rgba(200,134,10,.07);
  --smoke:rgba(0,0,0,.035);
  --muted:#9C8A78;
  --success-bg:rgba(16,185,129,.1);
  --warn-bg:rgba(200,134,10,.08);
  --danger-bg:rgba(239,68,68,.08);
}

/* ════════════════════════════════════════
   RESET
════════════════════════════════════════ */
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;font-family:'Sora',sans-serif}
body{
  background:var(--bg); color:var(--t1);
  overflow:hidden;
  transition:background var(--dur) var(--ease),color var(--dur) var(--ease);
}
a{text-decoration:none;color:inherit}
button{font-family:'Sora',sans-serif}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════════════════════════════════════════
   SHELL
════════════════════════════════════════ */
.shell{display:flex;height:100vh;overflow:hidden}

/* ════════════════════════════════════════
   SIDEBAR
════════════════════════════════════════ */
.sidebar{
  width:var(--sb-w); min-width:var(--sb-w);
  background:var(--bg-sb);
  border-right:1px solid var(--bdr);
  display:flex; flex-direction:column;
  height:100vh; position:relative; z-index:200;
  transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),
             transform var(--dur) var(--ease),
             background var(--dur) var(--ease),
             border-color var(--dur) var(--ease);
  overflow:hidden;
}
.sidebar.mini{width:var(--sb-mini);min-width:var(--sb-mini)}

/* brand */
.sb-brand{
  height:var(--top-h); display:flex; align-items:center; gap:.85rem;
  padding:0 1.15rem; border-bottom:1px solid var(--bdr);
  flex-shrink:0; overflow:hidden;
  transition:border-color var(--dur) var(--ease);
}
.sb-logo{
  width:36px;height:36px;border-radius:10px;flex-shrink:0;
  background:linear-gradient(135deg,var(--gold) 0%,#f97316 100%);
  display:flex;align-items:center;justify-content:center;
  font-size:1.1rem;box-shadow:0 4px 16px rgba(240,180,41,.28);
}
.sb-name{overflow:hidden;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-name strong{display:block;font-size:.95rem;font-weight:800;letter-spacing:-.03em;white-space:nowrap;color:var(--sb-text-on);transition:color var(--dur) var(--ease)}
.sb-name span{display:block;font-size:.64rem;color:var(--gold);font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.sidebar.mini .sb-name{opacity:0;width:0}

/* collapse btn */
.sb-toggle{
  position:absolute;top:calc(var(--top-h)/2);right:-13px;
  transform:translateY(-50%);
  width:26px;height:26px;border-radius:50%;
  background:var(--bg-card);border:1px solid var(--bdr-md);
  color:var(--t2);cursor:pointer;font-size:.62rem;
  display:flex;align-items:center;justify-content:center;
  transition:all var(--dur) var(--ease),background var(--dur) var(--ease);z-index:10;
  box-shadow:0 2px 10px rgba(0,0,0,.25);
}
.sb-toggle:hover{background:var(--gold);color:#fff;border-color:var(--gold)}
.sidebar.mini .sb-toggle i{transform:rotate(180deg)}

/* scroll zone */
.sb-body{flex:1;overflow-y:auto;overflow-x:hidden;padding:.75rem 0}
.sb-body::-webkit-scrollbar{width:3px}

/* section labels */
.sb-sep{
  font-size:.6rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;
  color:var(--sb-sep);padding:.55rem 1.2rem .25rem;white-space:nowrap;
  transition:opacity var(--dur) var(--ease),color var(--dur) var(--ease);
}
.sidebar.mini .sb-sep{opacity:0}

/* nav item */
.nav-link{
  display:flex;align-items:center;gap:.8rem;
  padding:.58rem 1rem; margin:.06rem .5rem;
  border-radius:var(--r-sm);color:var(--sb-text);font-size:.82rem;font-weight:500;
  white-space:nowrap;overflow:hidden;position:relative;
  transition:background var(--dur) var(--ease),color var(--dur) var(--ease);
}
.nav-link:hover{background:var(--bg-hover);color:var(--sb-text-on)}
.nav-link.on{background:var(--gold-d);color:var(--gold);font-weight:700}
.nav-link.on::before{
  content:'';position:absolute;left:0;top:22%;bottom:22%;
  width:3px;background:var(--gold);border-radius:0 3px 3px 0;
}
/* admin links use purple accent */
.nav-link.adm.on{background:var(--purple-d);color:var(--purple)}
.nav-link.adm.on::before{background:var(--purple)}
.nav-link .ni{
  width:32px;height:32px;border-radius:8px;flex-shrink:0;
  display:flex;align-items:center;justify-content:center;font-size:.88rem;
  transition:background var(--dur) var(--ease);
}
.nav-link:hover .ni,.nav-link.on .ni{background:var(--bg-sb-sec)}
.nav-lbl{flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sidebar.mini .nav-lbl{opacity:0;width:0}
.sidebar.mini .nav-link{justify-content:center;padding:.58rem;margin:.06rem .68rem}
/* badge */
.nb{
  background:var(--red);color:#fff;border-radius:999px;
  font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0;
  transition:opacity var(--dur) var(--ease);
}
.sidebar.mini .nb{display:none}
/* tooltip when mini */
.sidebar.mini .nav-link::after{
  content:attr(data-tip);
  position:absolute;left:calc(100% + 10px);top:50%;
  transform:translateY(-50%);
  background:var(--bg-card);border:1px solid var(--bdr-md);
  color:var(--t1);font-size:.74rem;font-weight:600;
  padding:.3rem .7rem;border-radius:7px;white-space:nowrap;
  pointer-events:none;opacity:0;
  transition:opacity .15s var(--ease);z-index:999;
  box-shadow:0 6px 22px rgba(0,0,0,.3);
}
.sidebar.mini .nav-link:hover::after{opacity:1}

/* profile footer */
.sb-foot{
  border-top:1px solid var(--bdr);padding:.8rem 1rem;
  display:flex;align-items:center;gap:.7rem;flex-shrink:0;overflow:hidden;
  transition:border-color var(--dur) var(--ease);
}
.sb-av{
  width:36px;height:36px;border-radius:10px;flex-shrink:0;
  background:linear-gradient(135deg,var(--blue),var(--purple));
  display:flex;align-items:center;justify-content:center;
  font-size:.82rem;font-weight:700;color:#fff;
}
.sb-pi{overflow:hidden;flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-pn{font-size:.81rem;font-weight:700;color:var(--sb-text-on);white-space:nowrap;transition:color var(--dur) var(--ease)}
.sb-pr{font-size:.67rem;color:var(--sb-text);white-space:nowrap;transition:color var(--dur) var(--ease)}
.sidebar.mini .sb-pi{opacity:0;width:0}
.sidebar.mini .sb-foot{justify-content:center}

/* ════════════════════════════════════════
   MAIN
════════════════════════════════════════ */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}

/* ════════════════════════════════════════
   TOPBAR
════════════════════════════════════════ */
.topbar{
  height:var(--top-h);min-height:var(--top-h);
  background:rgba(8,12,20,.88);
  border-bottom:1px solid var(--bdr);
  backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);
  display:flex;align-items:center;gap:.7rem;
  padding:0 1.5rem;z-index:100;flex-shrink:0;
  transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease);
}
[data-theme="light"] .topbar{background:rgba(238,242,248,.9)}
.tp-burger{
  display:none;width:36px;height:36px;border-radius:var(--r-sm);
  background:none;border:1px solid var(--bdr);color:var(--t2);
  cursor:pointer;font-size:.95rem;align-items:center;justify-content:center;
  transition:all var(--dur) var(--ease);
}
.tp-burger:hover{background:var(--bg-hover);color:var(--t1)}
.breadcrumb{display:flex;align-items:center;gap:.4rem;font-size:.78rem;color:var(--t2);flex-shrink:0}
.breadcrumb .cur{color:var(--t1);font-weight:700}
.breadcrumb .sep{color:var(--t3)}
.tp-right{display:flex;align-items:center;gap:.45rem;margin-left:auto}
.icon-btn{
  width:36px;height:36px;border-radius:var(--r-sm);
  background:none;border:1px solid var(--bdr);
  color:var(--t2);cursor:pointer;font-size:.88rem;
  display:flex;align-items:center;justify-content:center;
  position:relative;transition:all var(--dur) var(--ease);
}
.icon-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.ndot{
  position:absolute;top:5px;right:5px;
  width:7px;height:7px;border-radius:50%;
  background:var(--red);border:2px solid var(--bg);
  animation:ndot-pulse 2s ease infinite;
}
@keyframes ndot-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 4px rgba(239,68,68,0)}}

/* user chip */
.user-wrap{position:relative}
.user-chip{
  display:flex;align-items:center;gap:.5rem;
  background:var(--bg-input);border:1px solid var(--bdr);
  border-radius:999px;padding:.25rem .7rem .25rem .25rem;
  cursor:pointer;transition:border-color var(--dur) var(--ease),background var(--dur) var(--ease);
  user-select:none;
}
.user-chip:hover{border-color:var(--bdr-md);background:var(--bg-hover)}
.user-chip.open{border-color:var(--gold);box-shadow:0 0 0 3px rgba(240,180,41,.12)}
.chip-av{
  width:27px;height:27px;border-radius:50%;
  background:linear-gradient(135deg,var(--blue),var(--purple));
  display:flex;align-items:center;justify-content:center;
  font-size:.68rem;font-weight:700;color:#fff;flex-shrink:0;
}
.chip-name{font-size:.76rem;font-weight:700;color:var(--t1)}
.chip-caret{font-size:.52rem;color:var(--t3);margin-left:.1rem;transition:transform var(--dur) var(--ease)}
.user-chip.open .chip-caret{transform:rotate(180deg)}

/* user dropdown */
.user-dd{
  position:absolute;top:calc(100% + .5rem);right:0;
  width:230px;background:var(--bg-card);border:1px solid var(--bdr-md);
  border-radius:var(--r);overflow:hidden;
  box-shadow:0 20px 55px rgba(0,0,0,.4);
  opacity:0;visibility:hidden;transform:translateY(-6px) scale(.98);
  transform-origin:top right;
  transition:all .22s var(--ease);z-index:1000;
}
.user-dd.open{opacity:1;visibility:visible;transform:translateY(0) scale(1)}
.udd-head{
  padding:.85rem 1rem;
  background:linear-gradient(135deg,rgba(240,180,41,.06),rgba(200,134,10,.04));
  border-bottom:1px solid var(--bdr);
}
.udd-av-wrap{display:flex;align-items:center;gap:.65rem;margin-bottom:.4rem}
.udd-av{
  width:38px;height:38px;border-radius:10px;
  background:linear-gradient(135deg,var(--blue),var(--purple));
  display:flex;align-items:center;justify-content:center;
  font-size:.88rem;font-weight:700;color:#fff;
  box-shadow:0 4px 14px rgba(59,130,246,.3);flex-shrink:0;
}
.udd-name{font-size:.86rem;font-weight:700;color:var(--t1)}
.udd-email{font-size:.7rem;color:var(--t3);margin-top:.06rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:140px}
.udd-role-badge{
  display:inline-flex;align-items:center;gap:.3rem;
  background:var(--gold-d);color:var(--gold);
  border-radius:999px;padding:.15rem .55rem;font-size:.64rem;font-weight:700;
}
.udd-menu{padding:.35rem 0}
.udd-item{
  display:flex;align-items:center;gap:.65rem;
  padding:.6rem 1rem;font-size:.8rem;font-weight:500;
  color:var(--t2);cursor:pointer;
  transition:background var(--dur) var(--ease),color var(--dur) var(--ease);
}
.udd-item:hover{background:var(--bg-hover);color:var(--t1)}
.udd-item .udd-ico{
  width:28px;height:28px;border-radius:7px;
  display:flex;align-items:center;justify-content:center;
  font-size:.76rem;flex-shrink:0;
  transition:background var(--dur) var(--ease);
}
.udd-item:hover .udd-ico{background:var(--bg-sb-sec)}
.udd-item.danger{color:var(--red)}
.udd-item.danger:hover{background:var(--red-d)}
.udd-item.danger .udd-ico{color:var(--red)}
.udd-sep{height:1px;background:var(--bdr);margin:.25rem 0}

/* ════════════════════════════════════════
   PAGE
════════════════════════════════════════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 2.5rem;scroll-behavior:smooth}
.page::-webkit-scrollbar{width:4px}
.page::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════════════════════════════════════════
   TOURS — PAGE-SPECIFIC STYLES
════════════════════════════════════════ */

/* Page header */
.tours-header{
  display:flex;justify-content:space-between;align-items:flex-start;
  margin-bottom:1.8rem;gap:1rem;flex-wrap:wrap;
  animation:fsd .5s var(--ease) both;
}
.page-title{
  font-family:'Playfair Display',Georgia,serif;
  font-size:clamp(1.4rem,3vw,1.85rem);
  color:var(--gold-main);letter-spacing:-.02em;
  margin:0 0 .22rem;display:flex;align-items:center;gap:.5rem;
}
.page-subtitle{color:var(--muted);font-size:.8rem;font-weight:300;font-family:'DM Sans',sans-serif}

/* Stat pills */
.stat-pills{display:flex;gap:.55rem;flex-wrap:wrap;margin-bottom:1.3rem;animation:fsd .5s var(--ease) .08s both}
.stat-pill{
  display:flex;align-items:center;gap:.45rem;
  background:var(--bg-card);border:1px solid var(--bdr);
  border-radius:999px;padding:.35rem .9rem;
  font-size:.76rem;font-weight:500;color:var(--t2);
  box-shadow:0 2px 8px rgba(0,0,0,.1);
  transition:all var(--dur) var(--ease);font-family:'DM Sans',sans-serif;
}
.stat-pill:hover{border-color:var(--gold);box-shadow:0 4px 14px rgba(240,180,41,.15);transform:translateY(-1px)}
.pill-dot{width:7px;height:7px;border-radius:50%;flex-shrink:0}
.dot-pending{background:var(--gold-main)}
.dot-done{background:var(--success)}
.dot-total{background:#A0522D}
.pill-num{font-family:'Playfair Display',serif;font-size:.95rem;color:var(--gold)}

/* Filter bar */
.filter-bar{
  display:flex;gap:.7rem;align-items:center;flex-wrap:wrap;
  margin-bottom:1.2rem;animation:fsd .5s var(--ease) .14s both;
}
.filter-bar .form-select,
.filter-bar .search-input{
  border:1px solid var(--bdr);border-radius:var(--r-sm);
  padding:.44rem .82rem;font-size:.8rem;
  background:var(--bg-input);color:var(--t1);outline:none;
  font-family:'Sora',sans-serif;
  transition:border-color .2s,box-shadow .2s;
}
.filter-bar .form-select:focus,
.filter-bar .search-input:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(240,180,41,.12)}
.search-wrapper{position:relative;flex:1;min-width:200px;max-width:300px}
.search-wrapper .search-icon{
  position:absolute;left:.8rem;top:50%;transform:translateY(-50%);
  color:var(--t3);font-size:.76rem;pointer-events:none;
  transition:color var(--dur) var(--ease);
}
.search-wrapper:focus-within .search-icon{color:var(--gold)}
.search-wrapper .search-input{width:100%;padding-left:2.2rem}

.btn-filter{
  background:var(--bg-card);color:var(--t1);border:1px solid var(--bdr);
  border-radius:var(--r-sm);padding:.44rem 1.1rem;font-size:.8rem;font-weight:600;
  cursor:pointer;transition:all var(--dur) var(--ease);
  display:flex;align-items:center;gap:.4rem;
  font-family:'Sora',sans-serif;
}
.btn-filter:hover{background:var(--bg-hover);border-color:var(--bdr-md)}

/* Tours card */
.tours-card{
  background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);
  overflow:hidden;animation:fu .5s var(--ease) .2s both;
  transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease);
}
[data-theme="light"] .tours-card{border-color:rgba(200,134,10,.14)}

/* Table */
.tours-table{width:100%;border-collapse:collapse;font-family:'DM Sans',sans-serif;font-size:.82rem}
.tours-table thead th{
  background:linear-gradient(135deg,#3d1f0a 0%,#5a2e14 100%);
  color:rgba(255,210,130,.88);
  font-size:.67rem;font-weight:700;letter-spacing:.07em;text-transform:uppercase;
  padding:.82rem 1rem;white-space:nowrap;border:none;
}
[data-theme="light"] .tours-table thead th{
  background:linear-gradient(135deg,#6B3A1F 0%,#A0522D 100%);color:#fff;
}
.tours-table tbody tr{
  border-bottom:1px solid var(--bdr);
  transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease);
  opacity:0;transform:translateX(-6px);
}
.tours-table tbody tr.in{opacity:1;transform:translateX(0);transition:opacity .32s var(--ease),transform .32s var(--ease),background var(--dur) var(--ease)}
.tours-table tbody tr:last-child{border-bottom:none}
.tours-table tbody tr:hover{background:var(--gold-pale)}
.tours-table td{padding:.82rem 1rem;color:var(--t2);vertical-align:middle}

.tour-num-badge{
  display:inline-flex;align-items:center;justify-content:center;
  width:32px;height:32px;border-radius:50%;
  background:linear-gradient(135deg,var(--gold-main),var(--gold-deep));
  color:#fff;font-family:'Playfair Display',serif;font-size:.85rem;font-weight:700;
  box-shadow:0 2px 8px rgba(200,134,10,.35);flex-shrink:0;
}
.tour-num-cell{display:flex;align-items:center;gap:.6rem}
.tour-num-label{font-size:.72rem;color:var(--muted);font-weight:400}

.tontine-chip{
  display:inline-flex;align-items:center;gap:.32rem;
  background:var(--smoke);border-radius:var(--r-sm);
  padding:.22rem .6rem;font-size:.76rem;color:var(--gold);
  font-weight:600;max-width:175px;overflow:hidden;
  text-overflow:ellipsis;white-space:nowrap;
}
[data-theme="light"] .tontine-chip{background:rgba(200,134,10,.09);color:var(--gold-deep)}

.member-cell{display:flex;align-items:center;gap:.6rem}
.member-avatar{
  width:30px;height:30px;border-radius:50%;
  background:linear-gradient(135deg,#5a2e14,#3d1f0a);
  color:rgba(255,210,130,.9);
  display:flex;align-items:center;justify-content:center;
  font-size:.68rem;font-weight:700;flex-shrink:0;letter-spacing:.03em;
}
[data-theme="light"] .member-avatar{background:linear-gradient(135deg,#A0522D,#6B3A1F);color:#fff}
.member-name{font-weight:600;color:var(--t1);font-size:.84rem}

.date-cell{display:flex;flex-direction:column;gap:.08rem}
.date-main{font-weight:600;color:var(--t1);font-family:'JetBrains Mono',monospace;font-size:.76rem}
.date-label{font-size:.69rem;color:var(--muted)}

.montant-cell{font-family:'JetBrains Mono',monospace;font-size:.82rem;font-weight:700;color:var(--green);white-space:nowrap}

/* Status badges */
.badge-statut{
  display:inline-flex;align-items:center;gap:.3rem;
  border-radius:999px;padding:.24rem .75rem;
  font-size:.68rem;font-weight:700;letter-spacing:.03em;
}
.badge-statut::before{content:'';width:5px;height:5px;border-radius:50%;background:currentColor;opacity:.75}
.badge-en_attente{background:var(--warn-bg);color:var(--gold);border:1px solid rgba(240,180,41,.2)}
.badge-effectue{background:var(--success-bg);color:var(--success);border:1px solid rgba(16,185,129,.2)}
.badge-annule{background:var(--danger-bg);color:var(--danger);border:1px solid rgba(239,68,68,.2)}

/* Action buttons */
.btn-action{
  display:inline-flex;align-items:center;justify-content:center;
  width:30px;height:30px;border-radius:var(--r-sm);
  border:1px solid currentColor;background:transparent;cursor:pointer;
  transition:all var(--dur) var(--ease);font-size:.74rem;
}
.btn-action-success{color:var(--success)}
.btn-action-success:hover{background:var(--success);color:#fff;border-color:var(--success);box-shadow:0 3px 10px rgba(16,185,129,.3);transform:scale(1.1)}
.btn-action-danger{color:var(--red)}
.btn-action-danger:hover{background:var(--red);color:#fff;border-color:var(--red);box-shadow:0 3px 10px rgba(239,68,68,.3);transform:scale(1.1)}

/* Primary button */
.btn-primary-custom{
  background:linear-gradient(135deg,var(--gold-main) 0%,var(--gold-deep) 100%);
  color:#fff;border:none;border-radius:var(--r-sm);
  padding:.52rem 1.25rem;font-size:.82rem;font-weight:700;cursor:pointer;
  transition:all var(--dur) var(--ease);
  box-shadow:0 4px 14px rgba(200,134,10,.35);
  display:inline-flex;align-items:center;gap:.42rem;
  white-space:nowrap;text-decoration:none;font-family:'Sora',sans-serif;
}
.btn-primary-custom:hover{transform:translateY(-2px);box-shadow:0 6px 20px rgba(200,134,10,.45);filter:brightness(1.06);color:#fff}

/* Alert */
.alert-tours{
  display:flex;align-items:center;gap:.75rem;
  border-radius:var(--r-sm);padding:.82rem 1.1rem;
  margin-bottom:1.2rem;font-size:.82rem;font-weight:500;
  border:1px solid transparent;animation:fsd .4s var(--ease) both;
  font-family:'DM Sans',sans-serif;
}
.alert-tours.alert-success{background:var(--success-bg);color:var(--success);border-color:rgba(16,185,129,.2)}
.alert-tours.alert-warning{background:var(--warn-bg);color:var(--gold);border-color:rgba(240,180,41,.2)}
.alert-tours .btn-close-alert{
  margin-left:auto;background:none;border:none;
  font-size:1rem;cursor:pointer;opacity:.5;
  transition:opacity var(--dur) var(--ease);color:currentColor;
}
.alert-tours .btn-close-alert:hover{opacity:1}

/* Table footer */
.tbl-foot{
  padding:.72rem 1rem;border-top:1px solid var(--bdr);
  display:flex;justify-content:space-between;align-items:center;flex-wrap:wrap;gap:.5rem;
  transition:border-color var(--dur) var(--ease);
}
.tbl-foot span{font-size:.74rem;color:var(--muted);font-family:'DM Sans',sans-serif;display:flex;align-items:center;gap:.3rem}

/* Empty state */
.empty-state{text-align:center;padding:3.5rem 1rem;color:var(--muted)}
.empty-state .empty-icon{font-size:2.2rem;margin-bottom:.9rem;display:block;opacity:.3}
.empty-state p{font-size:.85rem;font-family:'DM Sans',sans-serif}

/* Modals */
.modal-content{border:none;border-radius:var(--r);box-shadow:0 24px 60px rgba(0,0,0,.5);overflow:hidden;background:var(--bg-card)}
.modal-header{background:linear-gradient(135deg,#3d1f0a 0%,#6B3A1F 100%);color:rgba(255,210,130,.92);border:none;padding:1.2rem 1.4rem}
[data-theme="light"] .modal-header{background:linear-gradient(135deg,#6B3A1F 0%,#A0522D 100%);color:#fff}
.modal-header .modal-title{font-family:'Playfair Display',serif;font-size:1.05rem}
.modal-header .btn-close{filter:brightness(0) invert(1);opacity:.7}
.modal-body{padding:1.4rem;background:var(--bg)}
.modal-footer{background:var(--bg-card);border:none;padding:.9rem 1.4rem}
.modal-body .form-label{font-size:.72rem;font-weight:700;color:var(--t3);text-transform:uppercase;letter-spacing:.06em;margin-bottom:.32rem;display:block}
.modal-body .form-select,
.modal-body .form-control{
  border:1px solid var(--bdr);border-radius:var(--r-sm);
  padding:.5rem .82rem;font-size:.84rem;
  background:var(--bg-input);color:var(--t1);outline:none;
  font-family:'Sora',sans-serif;width:100%;
  transition:border-color .2s,box-shadow .2s;
}
.modal-body .form-select:focus,
.modal-body .form-control:focus{border-color:var(--gold);box-shadow:0 0 0 3px rgba(240,180,41,.12)}
.tour-preview{
  display:none;margin-top:1rem;padding:.7rem 1rem;
  background:var(--gold-d);border-radius:var(--r-sm);
  border:1px solid rgba(240,180,41,.2);font-size:.8rem;color:var(--gold);
  font-family:'DM Sans',sans-serif;
}
.btn-confirm-success{
  background:linear-gradient(135deg,var(--green),#0f9b6e);color:#fff;border:none;
  border-radius:var(--r-sm);padding:.5rem 1.25rem;font-weight:700;cursor:pointer;
  transition:all var(--dur) var(--ease);display:inline-flex;align-items:center;gap:.38rem;
  font-family:'Sora',sans-serif;font-size:.82rem;
}
.btn-confirm-success:hover{transform:translateY(-1px);box-shadow:0 4px 14px rgba(16,185,129,.4)}
.montant-display{
  display:none;margin-top:.9rem;padding:.6rem .9rem;
  background:var(--success-bg);border-radius:var(--r-sm);
  color:var(--success);font-weight:700;font-size:.86rem;font-family:'DM Sans',sans-serif;
}

/* Highlight new row */
.row-highlight{animation:highlightRow .9s var(--ease) forwards!important}
@keyframes highlightRow{
  0%{background:rgba(240,180,41,.12)}
  100%{background:transparent}
}

/* Loader */
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s var(--ease),visibility .4s var(--ease)}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:42px;height:42px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}

/* Mobile overlay */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}

/* Keyframes */
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)}}

/* Responsive */
@media(max-width:900px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}
  .sidebar.mob-open{transform:translateX(0)}
  .tp-burger{display:flex}
  .page{padding:1.1rem .9rem 2rem}
}
@media(max-width:768px){
  .tours-header{flex-direction:column}
  .btn-primary-custom{width:100%;justify-content:center}
  .filter-bar{flex-direction:column}
  .filter-bar .form-select,.search-wrapper,.btn-filter{width:100%;max-width:100%}
  /* Card layout on mobile */
  .tours-table thead{display:none}
  .tours-table,.tours-table tbody,.tours-table tr,.tours-table td{display:block;width:100%}
  .tours-table tbody tr{
    border:1px solid var(--bdr);border-radius:var(--r-sm);
    margin-bottom:.7rem;padding:.7rem;background:var(--bg-card);
  }
  .tours-table td{padding:.32rem .5rem;display:flex;align-items:center;font-size:.82rem}
  .tours-table td::before{content:attr(data-label);font-size:.69rem;font-weight:700;text-transform:uppercase;letter-spacing:.06em;color:var(--muted);min-width:96px;flex-shrink:0}
  .tours-table td[data-label="Actions"]{justify-content:flex-end;padding-top:.6rem;border-top:1px solid var(--bdr);margin-top:.5rem}
  .tours-table td[data-label="Actions"]::before{display:none}
}
@media(max-width:600px){
  .stat-pills{gap:.38rem}
  .stat-pill{padding:.28rem .72rem;font-size:.72rem}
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

    <a href="index.php"       class="nav-link" data-tip="Dashboard">
      <div class="ni"><i class="fas fa-chart-pie"></i></div>
      <span class="nav-lbl">Tableau de bord</span>
    </a>
    <a href="membres.php"     class="nav-link" data-tip="Membres">
      <div class="ni"><i class="fas fa-users"></i></div>
      <span class="nav-lbl">Membres</span>
    </a>
    <a href="tontines.php"    class="nav-link" data-tip="Tontines">
      <div class="ni"><i class="fas fa-piggy-bank"></i></div>
      <span class="nav-lbl">Tontines</span>
    </a>
    <a href="cotisations.php" class="nav-link" data-tip="Cotisations">
      <div class="ni"><i class="fas fa-coins"></i></div>
      <span class="nav-lbl">Cotisations</span>
    </a>
    <a href="tours.php"       class="nav-link on" data-tip="Tours">
      <div class="ni"><i class="fas fa-rotate"></i></div>
      <span class="nav-lbl">Tours</span>
    </a>

    <div class="sb-sep">Gestion</div>

    <a href="notifications.php" class="nav-link" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div>
      <span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs > 0): ?><span class="nb"><?= $nbNotifs ?></span><?php endif ?>
    </a>
    <a href="rapports.php"    class="nav-link" data-tip="Rapports">
      <div class="ni"><i class="fas fa-file-chart-column"></i></div>
      <span class="nav-lbl">Rapports</span>
    </a>

    <?php if($isAdmin): ?>
    <div class="sb-sep">Administration</div>
    <a href="admin_users.php" class="nav-link adm" data-tip="Utilisateurs">
      <div class="ni"><i class="fas fa-users-cog"></i></div>
      <span class="nav-lbl">Utilisateurs</span>
    </a>
    <a href="settings.php"    class="nav-link adm" data-tip="Paramètres">
      <div class="ni"><i class="fas fa-sliders"></i></div>
      <span class="nav-lbl">Paramètres</span>
    </a>
    <?php endif ?>

  </div>

  <div class="sb-foot">
    <div class="sb-av"><?= h($userInit) ?></div>
    <div class="sb-pi">
      <div class="sb-pn"><?= h($userName) ?></div>
      <div class="sb-pr"><?= $userRole ?></div>
    </div>
  </div>

</aside>

<!-- ══════════════════════ MAIN ══════════════════════ -->
<div class="main">

  <!-- TOPBAR -->
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()"><i class="fas fa-bars"></i></button>

    <nav class="breadcrumb">
      TontineApp
      <span class="sep">/</span>
      <span class="cur">Tours de paiement</span>
    </nav>

    <div class="tp-right">

      <button class="icon-btn" title="Notifications" onclick="location.href='notifications.php'">
        <i class="fas fa-bell"></i>
        <?php if($nbNotifs > 0): ?><span class="ndot"></span><?php endif ?>
      </button>

      <button class="icon-btn" id="themeBtn" title="Changer le thème">
        <i class="fas fa-moon" id="themeIco"></i>
      </button>

      <div class="user-wrap" id="userWrap">
        <div class="user-chip" id="userChip">
          <div class="chip-av"><?= h($userInit) ?></div>
          <span class="chip-name"><?= h($userName) ?></span>
          <i class="fas fa-chevron-down chip-caret"></i>
        </div>
        <div class="user-dd" id="userDd">
          <div class="udd-head">
            <div class="udd-av-wrap">
              <div class="udd-av"><?= h($userInit) ?></div>
              <div>
                <div class="udd-name"><?= h($userName) ?></div>
                <div class="udd-email"><?= h($userEmail) ?></div>
              </div>
            </div>
            <span class="udd-role-badge">
              <i class="fas fa-<?= $isAdmin ? 'shield-halved' : 'user' ?>"></i>
              <?= $userRole ?>
            </span>
          </div>
          <div class="udd-menu">
            <a href="profil.php" class="udd-item">
              <div class="udd-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-user-circle"></i></div>
              Mon profil
            </a>
            <a href="settings.php" class="udd-item">
              <div class="udd-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-sliders"></i></div>
              Paramètres
            </a>
            <?php if($isAdmin): ?>
            <a href="admin_users.php" class="udd-item">
              <div class="udd-ico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-users-cog"></i></div>
              Gestion utilisateurs
            </a>
            <?php endif ?>
            <div class="udd-sep"></div>
            <a href="logout.php" class="udd-item danger">
              <div class="udd-ico"><i class="fas fa-right-from-bracket"></i></div>
              Se déconnecter
            </a>
          </div>
        </div>
      </div>

      <button class="btn-primary-custom" data-bs-toggle="modal" data-bs-target="#modalAjout">
        <i class="fas fa-plus"></i> Planifier un tour
      </button>

    </div>
  </header>

  <!-- PAGE CONTENT -->
  <main class="page" id="page">

    <div class="tours-header">
      <div>
        <div class="page-title"><i class="fas fa-trophy"></i>Tours de paiement</div>
        <div class="page-subtitle">Planifier et suivre qui reçoit le pot</div>
      </div>
    </div>

    <!-- STAT PILLS -->
    <div class="stat-pills" id="statPills">
      <div class="stat-pill">
        <span class="pill-dot dot-total"></span>
        <span class="pill-num" id="countTotal">0</span>
        <span>tours au total</span>
      </div>
      <div class="stat-pill">
        <span class="pill-dot dot-pending"></span>
        <span class="pill-num" id="countPending">0</span>
        <span>en attente</span>
      </div>
      <div class="stat-pill">
        <span class="pill-dot dot-done"></span>
        <span class="pill-num" id="countDone">0</span>
        <span>effectués</span>
      </div>
    </div>

    <!-- ALERT -->
    <?php if ($message): ?>
    <div class="alert-tours alert-<?= $message['type'] === 'success' ? 'success' : 'warning' ?>" id="alertMsg">
      <i class="fas fa-<?= $message['type'] === 'success' ? 'check-circle' : 'exclamation-triangle' ?>"></i>
      <?= $message['text'] ?>
      <button class="btn-close-alert" onclick="dismissAlert()">✕</button>
    </div>
    <?php endif ?>

    <!-- FILTER BAR -->
    <form method="GET" class="filter-bar" id="filterForm">
      <select name="tontine" class="form-select" style="max-width:230px" onchange="this.form.submit()">
        <option value="">Toutes les tontines</option>
        <?php $tontines->data_seek(0); while ($t = $tontines->fetch_assoc()): ?>
        <option value="<?= $t['id'] ?>" <?= $filtTontine == $t['id'] ? 'selected' : '' ?>>
          <?= h($t['nom']) ?>
        </option>
        <?php endwhile ?>
      </select>

      <div class="search-wrapper">
        <i class="fas fa-search search-icon"></i>
        <input type="text" id="liveSearch" class="search-input"
               placeholder="Rechercher un membre, tontine…" autocomplete="off">
      </div>

      <button type="submit" class="btn-filter">
        <i class="fas fa-filter"></i> Filtrer
      </button>
    </form>

    <!-- TABLE CARD -->
    <div class="tours-card">
      <div style="overflow-x:auto">
        <table class="tours-table" id="toursTable">
          <thead>
            <tr>
              <th>Tour</th>
              <th>Tontine</th>
              <th>Membre bénéficiaire</th>
              <th>Date prévue</th>
              <th>Montant reçu</th>
              <th>Statut</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="tableBody">
          <?php
          $rows = [];
          while ($tour = $tours->fetch_assoc()) $rows[] = $tour;

          if (empty($rows)): ?>
            <tr id="emptyRow">
              <td colspan="7">
                <div class="empty-state">
                  <span class="empty-icon"><i class="fas fa-trophy"></i></span>
                  <p>Aucun tour planifié pour le moment.</p>
                </div>
              </td>
            </tr>
          <?php else: foreach ($rows as $tour):
            $ini = strtoupper(mb_substr($tour['prenom'], 0, 1) . mb_substr($tour['nom'], 0, 1)); ?>
            <tr class="tour-row"
                data-statut="<?= $tour['statut'] ?>"
                data-nom="<?= strtolower(h($tour['prenom']) . ' ' . h($tour['nom'])) ?>"
                data-tontine="<?= strtolower(h($tour['tontine_nom'])) ?>">

              <td data-label="Tour">
                <div class="tour-num-cell">
                  <span class="tour-num-badge"><?= $tour['numero_tour'] ?></span>
                  <span class="tour-num-label">Nº <?= $tour['numero_tour'] ?></span>
                </div>
              </td>
              <td data-label="Tontine">
                <span class="tontine-chip">
                  <i class="fas fa-layer-group" style="font-size:.68rem;opacity:.6"></i>
                  <?= h($tour['tontine_nom']) ?>
                </span>
              </td>
              <td data-label="Membre">
                <div class="member-cell">
                  <div class="member-avatar"><?= $ini ?></div>
                  <span class="member-name"><?= h($tour['prenom']) ?> <?= h($tour['nom']) ?></span>
                </div>
              </td>
              <td data-label="Date prévue">
                <div class="date-cell">
                  <?php if ($tour['date_prevue']): ?>
                    <span class="date-main"><?= date('d/m/Y', strtotime($tour['date_prevue'])) ?></span>
                    <span class="date-label"><?= date('l', strtotime($tour['date_prevue'])) ?></span>
                  <?php else: ?>
                    <span style="color:var(--muted)">—</span>
                  <?php endif ?>
                </div>
              </td>
              <td data-label="Montant reçu">
                <?php if ($tour['montant_recu']): ?>
                  <span class="montant-cell"><?= formatMontant($tour['montant_recu']) ?></span>
                <?php else: ?>
                  <span style="color:var(--muted)">—</span>
                <?php endif ?>
              </td>
              <td data-label="Statut">
                <span class="badge-statut badge-<?= $tour['statut'] ?>">
                  <?= ucfirst(str_replace('_', ' ', $tour['statut'])) ?>
                </span>
              </td>
              <td data-label="Actions">
                <div style="display:flex;gap:.38rem;align-items:center">
                  <?php if ($tour['statut'] === 'en_attente'): ?>
                  <button class="btn-action btn-action-success"
                          title="Confirmer versement"
                          onclick="remplirEffectuer(<?= $tour['id'] ?>, <?= $tour['montant_cotisation'] ?>)"
                          data-bs-toggle="modal" data-bs-target="#modalEffectuer">
                    <i class="fas fa-check"></i>
                  </button>
                  <?php endif ?>
                  <a href="?supprimer=<?= $tour['id'] ?><?= $filtTontine ? "&tontine=$filtTontine" : '' ?>"
                     class="btn-action btn-action-danger"
                     title="Supprimer"
                     onclick="return confirm('Supprimer ce tour ? Cette action est irréversible.')">
                    <i class="fas fa-trash"></i>
                  </a>
                </div>
              </td>
            </tr>
          <?php endforeach; endif ?>
          </tbody>
        </table>
      </div>

      <div class="tbl-foot">
        <span><i class="fas fa-list"></i><span id="visibleCount"><?= count($rows) ?></span> tour(s) affiché(s)</span>
        <span><i class="fas fa-clock"></i>Mis à jour le <?= date('d/m/Y à H:i') ?></span>
      </div>
    </div>

  </main>
</div><!-- /.main -->
</div><!-- /.shell -->


<!-- ─── MODAL PLANIFIER ─── -->
<div class="modal fade" id="modalAjout" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST" id="formAjout" novalidate>
        <input type="hidden" name="action" value="ajouter">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-trophy me-2"></i>Planifier un tour</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">Tontine *</label>
              <select name="tontine_id" class="form-select" required>
                <option value="">— Choisir —</option>
                <?php $tontines->data_seek(0); while ($t = $tontines->fetch_assoc()): ?>
                <option value="<?= $t['id'] ?>"><?= h($t['nom']) ?></option>
                <?php endwhile ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label">Membre bénéficiaire *</label>
              <select name="membre_id" class="form-select" required>
                <option value="">— Choisir —</option>
                <?php $membres->data_seek(0); while ($m = $membres->fetch_assoc()): ?>
                <option value="<?= $m['id'] ?>"><?= h($m['prenom']) ?> <?= h($m['nom']) ?></option>
                <?php endwhile ?>
              </select>
            </div>
            <div class="col-6">
              <label class="form-label">Numéro du tour *</label>
              <input type="number" name="numero_tour" class="form-control" required min="1" value="1" id="inputNumTour">
            </div>
            <div class="col-6">
              <label class="form-label">Date prévue</label>
              <input type="date" name="date_prevue" class="form-control" value="<?= date('Y-m-d') ?>">
            </div>
          </div>
          <div class="tour-preview" id="tourPreview">
            <i class="fas fa-eye me-1"></i><strong>Aperçu :</strong> <span id="previewText">—</span>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn-primary-custom"><i class="fas fa-save"></i> Planifier</button>
        </div>
      </form>
    </div>
  </div>
</div>

<!-- ─── MODAL EFFECTUER ─── -->
<div class="modal fade" id="modalEffectuer" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">
      <form method="POST" id="formEffectuer" novalidate>
        <input type="hidden" name="action" value="effectuer">
        <input type="hidden" name="id" id="eff_id">
        <div class="modal-header">
          <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Confirmer le versement</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>
        <div class="modal-body">
          <div class="row g-3">
            <div class="col-6">
              <label class="form-label">Montant reçu (FCFA) *</label>
              <input type="number" name="montant_recu" id="eff_montant" class="form-control" required min="1">
            </div>
            <div class="col-6">
              <label class="form-label">Date réelle *</label>
              <input type="date" name="date_reelle" class="form-control" required value="<?= date('Y-m-d') ?>">
            </div>
          </div>
          <div class="montant-display" id="montantDisplay">
            <i class="fas fa-coins me-1"></i>Montant : <span id="montantFormatted">—</span>
          </div>
        </div>
        <div class="modal-footer">
          <button type="button" class="btn btn-sm btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
          <button type="submit" class="btn-confirm-success"><i class="fas fa-check"></i> Confirmer</button>
        </div>
      </form>
    </div>
  </div>
</div>


<!-- Bootstrap JS (si pas déjà dans footer.php) -->
<script src="https://cdnjs.cloudflare.com/ajax/libs/bootstrap/5.3.2/js/bootstrap.bundle.min.js"></script>
<script>
/* ══════════════════════════════════════
   SIDEBAR
══════════════════════════════════════ */
const sb    = document.getElementById('sb');
let mini    = localStorage.getItem('sb_mini') === '1';
function setSb(m){ mini=m; sb.classList.toggle('mini',m); localStorage.setItem('sb_mini',m?'1':'0') }
setSb(mini);
document.getElementById('sbToggle').addEventListener('click', () => setSb(!mini));
function openSb(){ sb.classList.add('mob-open'); document.getElementById('sbo').classList.add('show') }
function closeSb(){ sb.classList.remove('mob-open'); document.getElementById('sbo').classList.remove('show') }

/* ══════════════════════════════════════
   THEME
══════════════════════════════════════ */
let theme = localStorage.getItem('tt') || 'dark';
function applyTheme(th){
  theme = th; localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}
applyTheme(theme);
document.getElementById('themeBtn').addEventListener('click', () => applyTheme(theme === 'dark' ? 'light' : 'dark'));

/* ══════════════════════════════════════
   USER DROPDOWN
══════════════════════════════════════ */
const userChip = document.getElementById('userChip');
const userDd   = document.getElementById('userDd');
userChip.addEventListener('click', e => {
  e.stopPropagation();
  const open = userDd.classList.toggle('open');
  userChip.classList.toggle('open', open);
});
document.addEventListener('click', () => {
  userDd.classList.remove('open');
  userChip.classList.remove('open');
});

/* ══════════════════════════════════════
   ANIMATED COUNTERS
══════════════════════════════════════ */
(function(){
  const rows    = document.querySelectorAll('.tour-row');
  const pending = [...rows].filter(r => r.dataset.statut === 'en_attente').length;
  const done    = [...rows].filter(r => r.dataset.statut === 'effectue').length;

  function anim(el, target, dur=720){
    const t0 = performance.now();
    const tick = now => {
      const p = Math.min((now - t0) / dur, 1);
      el.textContent = Math.round(p * target);
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  }
  anim(document.getElementById('countTotal'),   rows.length);
  anim(document.getElementById('countPending'), pending);
  anim(document.getElementById('countDone'),    done);
})();

/* ══════════════════════════════════════
   TABLE ROW REVEAL
══════════════════════════════════════ */
document.querySelectorAll('.tour-row').forEach((tr, i) => {
  setTimeout(() => tr.classList.add('in'), 200 + i * 55);
});

/* ══════════════════════════════════════
   LIVE SEARCH
══════════════════════════════════════ */
(function(){
  const input   = document.getElementById('liveSearch');
  const rows    = document.querySelectorAll('.tour-row');
  const countEl = document.getElementById('visibleCount');
  let   deb;
  input.addEventListener('input', () => {
    clearTimeout(deb);
    deb = setTimeout(() => {
      const q = input.value.toLowerCase().trim();
      let vis = 0;
      rows.forEach(r => {
        const match = !q || (r.dataset.nom + ' ' + r.dataset.tontine).includes(q);
        r.style.display = match ? '' : 'none';
        if (match) vis++;
      });
      countEl.textContent = vis;
      let je = document.getElementById('jsEmpty');
      if (vis === 0 && rows.length > 0) {
        if (!je) {
          je = document.createElement('tr'); je.id = 'jsEmpty';
          je.innerHTML = `<td colspan="7"><div class="empty-state">
            <span class="empty-icon"><i class="fas fa-search"></i></span>
            <p>Aucun résultat pour <strong>"${q}"</strong></p>
          </div></td>`;
          document.getElementById('tableBody').appendChild(je);
        } else { je.querySelector('strong').textContent = `"${q}"`; je.style.display = '' }
      } else if (je) { je.style.display = 'none' }
    }, 200);
  });
})();

/* ══════════════════════════════════════
   ALERT AUTO-DISMISS
══════════════════════════════════════ */
function dismissAlert(){
  const el = document.getElementById('alertMsg');
  if (!el) return;
  el.style.transition = 'opacity .4s, transform .4s';
  el.style.opacity = '0'; el.style.transform = 'translateY(-8px)';
  setTimeout(() => el.remove(), 420);
}
setTimeout(() => dismissAlert(), 5000);

/* ══════════════════════════════════════
   MODAL: EFFECTUER
══════════════════════════════════════ */
function remplirEffectuer(id, montant){
  document.getElementById('eff_id').value      = id;
  document.getElementById('eff_montant').value = montant;
  updateMontantDisplay(montant);
}
document.getElementById('eff_montant')?.addEventListener('input', function(){ updateMontantDisplay(this.value) });
function updateMontantDisplay(val){
  const disp = document.getElementById('montantDisplay');
  const fmt  = document.getElementById('montantFormatted');
  const n    = parseFloat(val);
  if (n > 0){ disp.style.display = 'block'; fmt.textContent = n.toLocaleString('fr-FR') + ' FCFA' }
  else { disp.style.display = 'none' }
}

/* ══════════════════════════════════════
   MODAL: APERÇU LIVE
══════════════════════════════════════ */
(function(){
  const selT   = document.querySelector('[name="tontine_id"]');
  const selM   = document.querySelector('[name="membre_id"]');
  const numI   = document.getElementById('inputNumTour');
  const prev   = document.getElementById('tourPreview');
  const prevTx = document.getElementById('previewText');
  function upd(){
    if (selT?.value && selM?.value && numI?.value){
      prev.style.display = 'block';
      prevTx.textContent = `Tour n°${numI.value} — ${selM.options[selM.selectedIndex].text} reçoit le pot de « ${selT.options[selT.selectedIndex].text} »`;
    } else { prev.style.display = 'none' }
  }
  selT?.addEventListener('change', upd); selM?.addEventListener('change', upd); numI?.addEventListener('input', upd);
})();

/* ══════════════════════════════════════
   FORM VALIDATION
══════════════════════════════════════ */
['formAjout','formEffectuer'].forEach(id => {
  const form = document.getElementById(id);
  if (!form) return;
  form.addEventListener('submit', function(e){
    let ok = true;
    this.querySelectorAll('[required]').forEach(f => {
      if (!f.value.trim()){
        f.style.borderColor = 'var(--red)'; f.style.boxShadow = '0 0 0 3px var(--red-d)'; ok = false;
        f.addEventListener('input', () => { f.style.borderColor = ''; f.style.boxShadow = '' }, { once:true });
      }
    });
    if (!ok) e.preventDefault();
  });
});

/* ══════════════════════════════════════
   HIGHLIGHT NEW ROW + MOBILE LABELS
══════════════════════════════════════ */
<?php if ($message && $message['type'] === 'success'): ?>
document.addEventListener('DOMContentLoaded', () => {
  const last = document.querySelector('#tableBody .tour-row:last-child');
  if (last){ last.classList.add('row-highlight'); last.scrollIntoView({ behavior:'smooth', block:'center' }) }
});
<?php endif ?>

// Mobile data-labels from thead
(function(){
  const headers = [...document.querySelectorAll('.tours-table thead th')].map(h => h.textContent.trim());
  document.querySelectorAll('.tours-table tbody tr.tour-row').forEach(tr => {
    tr.querySelectorAll('td').forEach((td, i) => { if (headers[i]) td.dataset.label = headers[i] });
  });
})();

/* ══════════════════════════════════════
   COLUMN SORT
══════════════════════════════════════ */
(function(){
  const ths  = document.querySelectorAll('.tours-table thead th');
  const tbody = document.getElementById('tableBody');
  let lastCol = -1, lastDir = 1;
  ths.forEach((th, ci) => {
    if (ci === ths.length - 1) return;
    th.style.cursor = 'pointer'; th.title = 'Trier';
    th.addEventListener('click', () => {
      const dir = lastCol === ci ? -lastDir : 1;
      lastCol = ci; lastDir = dir;
      ths.forEach(h => { h.style.opacity = '.7'; const s = h.querySelector('.si'); if (s) s.remove() });
      th.style.opacity = '1';
      const icon = document.createElement('span'); icon.className = 'si';
      icon.textContent = dir === 1 ? ' ↑' : ' ↓'; icon.style.fontSize = '.7rem'; th.appendChild(icon);
      [...tbody.querySelectorAll('tr.tour-row')]
        .sort((a, b) => {
          const at = a.cells[ci]?.textContent.trim() || '', bt = b.cells[ci]?.textContent.trim() || '';
          const an = parseFloat(at.replace(/\s/g,'').replace(',','.')), bn = parseFloat(bt.replace(/\s/g,'').replace(',','.'));
          return !isNaN(an) && !isNaN(bn) ? dir*(an-bn) : dir*at.localeCompare(bt,'fr');
        })
        .forEach(r => tbody.appendChild(r));
    });
  });
})();

/* ══════════════════════════════════════
   LOADER
══════════════════════════════════════ */
window.addEventListener('load', () => document.getElementById('loader').classList.add('out'));
</script>
</body>
</html>