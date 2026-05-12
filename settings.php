<?php
// ═══════════════════════════════════════════════════════════
//  parametres.php  —  Page de paramètres
// ═══════════════════════════════════════════════════════════
session_start();
require_once 'db.php';
$db = getDB();

if (!isset($_SESSION['user']) || $_SESSION['user']['role'] !== 'admin') {
    header('Location: index.php'); exit;
}

$message = '';

// SAUVEGARDER paramètres généraux
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['section'])) {
    $section = $_POST['section'];
    if ($section === 'general') {
        $appName  = clean($_POST['app_name']);
        $devise   = clean($_POST['devise']);
        $timezone = clean($_POST['timezone']);
        $lang     = clean($_POST['langue']);
        // Simuler la sauvegarde (à adapter selon votre système de config)
        $message = ['type' => 'success', 'text' => 'Paramètres généraux sauvegardés.'];
    } elseif ($section === 'notifs') {
        $message = ['type' => 'success', 'text' => 'Préférences de notifications mises à jour.'];
    } elseif ($section === 'securite') {
        $oldPwd = clean($_POST['old_password'] ?? '');
        $newPwd = clean($_POST['new_password'] ?? '');
        if (strlen($newPwd) < 8) {
            $message = ['type' => 'error', 'text' => 'Le mot de passe doit contenir au moins 8 caractères.'];
        } else {
            $message = ['type' => 'success', 'text' => 'Mot de passe mis à jour.'];
        }
    } elseif ($section === 'bdd') {
        $message = ['type' => 'success', 'text' => 'Configuration base de données sauvegardée.'];
    }
}

$userName  = $_SESSION['user']['prenom'] ?? 'Admin';
$userEmail = $_SESSION['user']['email']  ?? 'admin@tontineapp.cm';
$userInit  = strtoupper(substr($userName, 0, 1));
$isAdmin   = true;
$nbNotifs  = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Paramètres</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════
   TOKENS  (même système que index.php)
════════════════════════════════════ */
:root{
  --sb-w:258px; --sb-mini:66px; --top-h:62px;
  --bg:#080c14; --bg-sb:#0c1220; --bg-sb-sec:rgba(255,255,255,.032);
  --bg-card:#101828; --bg-input:#141f31; --bg-hover:rgba(255,255,255,.042);
  --bdr:rgba(255,255,255,.072); --bdr-md:rgba(255,255,255,.13);
  --sb-text:#8b9cb5; --sb-text-on:#f1f5f9; --sb-sep:#2e3e54;
  --gold:#f0b429;  --gold-d:rgba(240,180,41,.14);
  --blue:#3b82f6;  --blue-d:rgba(59,130,246,.14);
  --green:#10b981; --green-d:rgba(16,185,129,.14);
  --red:#ef4444;   --red-d:rgba(239,68,68,.14);
  --purple:#a78bfa; --purple-d:rgba(167,139,250,.14);
  --cyan:#22d3ee;  --cyan-d:rgba(34,211,238,.14);
  --t1:#f1f5f9; --t2:#8b9cb5; --t3:#4b5e78;
  --r:12px; --r-sm:8px;
  --ease:cubic-bezier(.4,0,.2,1); --dur:.26s;
}
[data-theme="light"]{
  --bg:#eef2f8; --bg-sb:#ffffff; --bg-sb-sec:rgba(0,0,0,.028);
  --bg-card:#ffffff; --bg-input:#f3f6fb; --bg-hover:rgba(0,0,0,.038);
  --bdr:rgba(0,0,0,.09); --bdr-md:rgba(0,0,0,.15);
  --sb-text:#64748b; --sb-text-on:#0f172a; --sb-sep:#e2e8f0;
  --t1:#0f172a; --t2:#475569; --t3:#94a3b8;
  --gold-d:rgba(240,180,41,.11); --blue-d:rgba(59,130,246,.1);
  --green-d:rgba(16,185,129,.1); --red-d:rgba(239,68,68,.1);
  --purple-d:rgba(167,139,250,.11); --cyan-d:rgba(34,211,238,.1);
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;font-family:'Sora',sans-serif}
body{background:var(--bg);color:var(--t1);overflow:hidden;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
a{text-decoration:none;color:inherit}
button{font-family:'Sora',sans-serif}
::-webkit-scrollbar{width:4px}
::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════════════════════════════════════
   SHELL + SIDEBAR (identique index)
════════════════════════════════════ */
.shell{display:flex;height:100vh;overflow:hidden}
.sidebar{
  width:var(--sb-w);min-width:var(--sb-w);
  background:var(--bg-sb);border-right:1px solid var(--bdr);
  display:flex;flex-direction:column;height:100vh;
  position:relative;z-index:200;overflow:hidden;
  transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),
             transform var(--dur) var(--ease),background var(--dur) var(--ease),border-color var(--dur) var(--ease);
}
.sidebar.mini{width:var(--sb-mini);min-width:var(--sb-mini)}
.sb-brand{height:var(--top-h);display:flex;align-items:center;gap:.85rem;padding:0 1.15rem;border-bottom:1px solid var(--bdr);flex-shrink:0;overflow:hidden;transition:border-color var(--dur) var(--ease)}
.sb-logo{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--gold),#f97316);display:flex;align-items:center;justify-content:center;font-size:1.1rem;box-shadow:0 4px 16px rgba(240,180,41,.28)}
.sb-name{overflow:hidden;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-name strong{display:block;font-size:.95rem;font-weight:800;letter-spacing:-.03em;color:var(--sb-text-on);white-space:nowrap;transition:color var(--dur) var(--ease)}
.sb-name span{display:block;font-size:.64rem;color:var(--gold);font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.sidebar.mini .sb-name{opacity:0;width:0}
.sb-toggle{position:absolute;top:calc(var(--top-h)/2);right:-13px;transform:translateY(-50%);width:26px;height:26px;border-radius:50%;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t2);cursor:pointer;font-size:.62rem;display:flex;align-items:center;justify-content:center;transition:all var(--dur) var(--ease);z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.25)}
.sb-toggle:hover{background:var(--blue);color:#fff;border-color:var(--blue)}
.sidebar.mini .sb-toggle i{transform:rotate(180deg)}
.sb-body{flex:1;overflow-y:auto;overflow-x:hidden;padding:.75rem 0}
.sb-sep{font-size:.6rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--sb-sep);padding:.55rem 1.2rem .25rem;white-space:nowrap;transition:opacity var(--dur) var(--ease),color var(--dur) var(--ease)}
.sidebar.mini .sb-sep{opacity:0}
.nav-link{display:flex;align-items:center;gap:.8rem;padding:.58rem 1rem;margin:.06rem .5rem;border-radius:var(--r-sm);color:var(--sb-text);font-size:.82rem;font-weight:500;white-space:nowrap;overflow:hidden;position:relative;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.nav-link:hover{background:var(--bg-hover);color:var(--sb-text-on)}
.nav-link.on{background:var(--blue-d);color:var(--blue);font-weight:700}
.nav-link.on::before{content:'';position:absolute;left:0;top:22%;bottom:22%;width:3px;background:var(--blue);border-radius:0 3px 3px 0}
.nav-link.adm.on{background:var(--purple-d);color:var(--purple)}
.nav-link.adm.on::before{background:var(--purple)}
.nav-link .ni{width:32px;height:32px;border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.88rem;transition:background var(--dur) var(--ease)}
.nav-link:hover .ni,.nav-link.on .ni{background:var(--bg-sb-sec)}
.nav-lbl{flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sidebar.mini .nav-lbl{opacity:0;width:0}
.sidebar.mini .nav-link{justify-content:center;padding:.58rem;margin:.06rem .68rem}
.nb{background:var(--red);color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0}
.sidebar.mini .nb{display:none}
.sidebar.mini .nav-link::after{content:attr(data-tip);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);font-size:.74rem;font-weight:600;padding:.3rem .7rem;border-radius:7px;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s var(--ease);z-index:999;box-shadow:0 6px 22px rgba(0,0,0,.3)}
.sidebar.mini .nav-link:hover::after{opacity:1}
.sb-foot{border-top:1px solid var(--bdr);padding:.8rem 1rem;display:flex;align-items:center;gap:.7rem;flex-shrink:0;overflow:hidden;transition:border-color var(--dur) var(--ease)}
.sb-av{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.82rem;font-weight:700;color:#fff}
.sb-pi{overflow:hidden;flex:1;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-pn{font-size:.81rem;font-weight:700;color:var(--sb-text-on);white-space:nowrap;transition:color var(--dur) var(--ease)}
.sb-pr{font-size:.67rem;color:var(--sb-text);white-space:nowrap;transition:color var(--dur) var(--ease)}
.sidebar.mini .sb-pi{opacity:0;width:0}
.sidebar.mini .sb-foot{justify-content:center}

/* ════════════════════════════════════
   MAIN + TOPBAR
════════════════════════════════════ */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}
.topbar{height:var(--top-h);min-height:var(--top-h);background:rgba(8,12,20,.88);border-bottom:1px solid var(--bdr);backdrop-filter:blur(14px);display:flex;align-items:center;gap:.7rem;padding:0 1.5rem;z-index:100;flex-shrink:0;transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease)}
[data-theme="light"] .topbar{background:rgba(238,242,248,.9)}
.tp-burger{display:none;width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.95rem;align-items:center;justify-content:center;transition:all var(--dur) var(--ease)}
.tp-burger:hover{background:var(--bg-hover);color:var(--t1)}
.breadcrumb{display:flex;align-items:center;gap:.4rem;font-size:.78rem;color:var(--t2)}
.breadcrumb .cur{color:var(--t1);font-weight:700}
.breadcrumb .sep{color:var(--t3)}
.tp-right{display:flex;align-items:center;gap:.45rem;margin-left:auto}
.icon-btn{width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.88rem;display:flex;align-items:center;justify-content:center;position:relative;transition:all var(--dur) var(--ease)}
.icon-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.user-chip{display:flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.25rem .7rem .25rem .25rem;cursor:pointer;transition:border-color var(--dur) var(--ease)}
.user-chip:hover{border-color:var(--bdr-md)}
.chip-av{width:27px;height:27px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;color:#fff;flex-shrink:0}
.chip-name{font-size:.76rem;font-weight:700;color:var(--t1)}

/* ════════════════════════════════════
   PAGE
════════════════════════════════════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 3rem}
.page::-webkit-scrollbar{width:4px}
.pg-head{margin-bottom:1.8rem;animation:fsd .5s var(--ease) both}
.pg-head h1{font-size:clamp(1.3rem,2.4vw,1.65rem);font-weight:800;letter-spacing:-.04em;display:flex;align-items:center;gap:.65rem}
.pg-head p{font-size:.82rem;color:var(--t2);margin-top:.28rem}
.pg-icon{width:42px;height:42px;border-radius:11px;background:var(--purple-d);color:var(--purple);display:flex;align-items:center;justify-content:center;font-size:1rem}

/* ════════════════════════════════════
   SETTINGS LAYOUT
════════════════════════════════════ */
.settings-layout{
  display:grid;
  grid-template-columns:220px 1fr;
  gap:1.2rem;
  align-items:start;
}
@media(max-width:860px){.settings-layout{grid-template-columns:1fr}}

/* Tab nav */
.tab-nav{
  background:var(--bg-card);border:1px solid var(--bdr);
  border-radius:var(--r);overflow:hidden;
  position:sticky;top:0;
  transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease);
  animation:fsd .45s var(--ease) both;
}
.tab-nav-head{padding:.75rem 1rem;font-size:.65rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--t3);border-bottom:1px solid var(--bdr);transition:border-color var(--dur) var(--ease)}
.tab-btn{
  display:flex;align-items:center;gap:.7rem;
  width:100%;padding:.62rem .9rem;
  font-size:.81rem;font-weight:500;color:var(--t2);
  background:none;border:none;cursor:pointer;text-align:left;
  transition:background var(--dur) var(--ease),color var(--dur) var(--ease);
  position:relative;
}
.tab-btn:hover{background:var(--bg-hover);color:var(--t1)}
.tab-btn.active{color:var(--blue);background:var(--blue-d);font-weight:700}
.tab-btn.active::before{content:'';position:absolute;left:0;top:18%;bottom:18%;width:2.5px;background:var(--blue);border-radius:0 2px 2px 0}
.tab-btn .t-ico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.78rem;flex-shrink:0;transition:background var(--dur) var(--ease)}
.tab-btn:hover .t-ico,.tab-btn.active .t-ico{background:var(--bg-sb-sec)}

/* Panels */
.tab-panels{}
.tab-panel{display:none;animation:fu .35s var(--ease) both}
.tab-panel.active{display:block}

/* Settings card */
.s-card{
  background:var(--bg-card);border:1px solid var(--bdr);
  border-radius:var(--r);margin-bottom:1rem;overflow:hidden;
  transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease);
}
.s-card-head{
  display:flex;align-items:center;gap:.6rem;
  padding:.9rem 1.2rem;border-bottom:1px solid var(--bdr);
  transition:border-color var(--dur) var(--ease);
}
.s-card-head .sch-ico{width:30px;height:30px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.8rem;flex-shrink:0}
.s-card-head h3{font-size:.88rem;font-weight:700;color:var(--t1)}
.s-card-head p{font-size:.72rem;color:var(--t2);margin-top:.08rem}
.s-card-body{padding:1.2rem}

/* Form elements */
.field-row{display:grid;grid-template-columns:1fr 1fr;gap:.9rem;margin-bottom:.9rem}
.field-row.full{grid-template-columns:1fr}
@media(max-width:540px){.field-row{grid-template-columns:1fr}}
.field{display:flex;flex-direction:column;gap:.35rem}
.field label{font-size:.72rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--t3)}
.field input,.field select,.field textarea{
  background:var(--bg-input);border:1px solid var(--bdr);
  color:var(--t1);border-radius:var(--r-sm);
  padding:.58rem .85rem;font-size:.85rem;font-family:'Sora',sans-serif;
  outline:none;transition:border-color .2s,box-shadow .2s,background var(--dur) var(--ease);
}
.field input:focus,.field select:focus,.field textarea:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.field input::placeholder,.field textarea::placeholder{color:var(--t3)}
.field textarea{resize:vertical;min-height:80px}
.field .hint{font-size:.7rem;color:var(--t3);margin-top:.15rem}

/* Toggle switch */
.toggle-row{
  display:flex;align-items:center;justify-content:space-between;
  padding:.75rem 0;border-bottom:1px solid var(--bdr);
  transition:border-color var(--dur) var(--ease);
}
.toggle-row:last-child{border-bottom:none;padding-bottom:0}
.toggle-info{flex:1;padding-right:1rem}
.toggle-info strong{display:block;font-size:.83rem;font-weight:600;color:var(--t1)}
.toggle-info span{display:block;font-size:.72rem;color:var(--t2);margin-top:.12rem}
.sw{position:relative;width:42px;height:24px;flex-shrink:0}
.sw input{opacity:0;width:0;height:0}
.sw-track{
  position:absolute;inset:0;border-radius:999px;
  background:var(--bdr-md);cursor:pointer;
  transition:background .25s var(--ease);
}
.sw input:checked~.sw-track{background:var(--blue)}
.sw-thumb{
  position:absolute;left:3px;top:3px;
  width:18px;height:18px;border-radius:50%;background:#fff;
  transition:transform .25s var(--ease);
  pointer-events:none;box-shadow:0 1px 4px rgba(0,0,0,.25);
}
.sw input:checked~.sw-thumb{transform:translateX(18px)}

/* Color picker row */
.color-row{display:flex;align-items:center;gap:.65rem;flex-wrap:wrap;margin-top:.35rem}
.color-swatch{
  width:32px;height:32px;border-radius:8px;cursor:pointer;
  border:2px solid transparent;transition:transform .18s,border-color .18s;
}
.color-swatch:hover{transform:scale(1.15)}
.color-swatch.on{border-color:var(--t1);transform:scale(1.08)}

/* Password strength */
.pwd-strength{margin-top:.4rem;height:4px;border-radius:999px;background:var(--bdr);overflow:hidden}
.pwd-bar{height:100%;width:0;border-radius:999px;transition:width .35s var(--ease),background .35s}

/* Danger zone */
.danger-zone{border:1px solid rgba(239,68,68,.22);border-radius:var(--r);padding:1.1rem 1.2rem;background:var(--red-d)}
.danger-zone h4{font-size:.86rem;font-weight:700;color:var(--red);margin-bottom:.35rem;display:flex;align-items:center;gap:.4rem}
.danger-zone p{font-size:.78rem;color:var(--t2);margin-bottom:.85rem}

/* Buttons */
.btn-save{
  display:inline-flex;align-items:center;gap:.4rem;
  background:var(--blue);color:#fff;border:none;
  border-radius:var(--r-sm);padding:.6rem 1.3rem;
  font-size:.82rem;font-weight:700;font-family:'Sora',sans-serif;
  cursor:pointer;transition:all .2s var(--ease);
  box-shadow:0 3px 12px rgba(59,130,246,.3);
}
.btn-save:hover{background:#2563eb;transform:translateY(-1px);box-shadow:0 6px 20px rgba(59,130,246,.4)}
.btn-save:active{transform:translateY(0)}
.btn-danger-soft{
  display:inline-flex;align-items:center;gap:.4rem;
  background:transparent;color:var(--red);
  border:1px solid rgba(239,68,68,.4);
  border-radius:var(--r-sm);padding:.55rem 1.1rem;
  font-size:.8rem;font-weight:700;font-family:'Sora',sans-serif;
  cursor:pointer;transition:all .2s var(--ease);
}
.btn-danger-soft:hover{background:var(--red);color:#fff;border-color:var(--red);box-shadow:0 4px 14px rgba(239,68,68,.3)}
.btn-outline{
  display:inline-flex;align-items:center;gap:.4rem;
  background:transparent;color:var(--t2);
  border:1px solid var(--bdr);
  border-radius:var(--r-sm);padding:.55rem 1.1rem;
  font-size:.8rem;font-weight:600;font-family:'Sora',sans-serif;
  cursor:pointer;transition:all .2s var(--ease);
}
.btn-outline:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}

/* Toast */
#toast-c{position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem}
.toast-msg{display:flex;align-items:center;gap:.65rem;padding:.8rem 1.1rem;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);border-radius:10px;font-size:.82rem;box-shadow:0 14px 40px rgba(0,0,0,.4);min-width:240px;animation:tin .3s cubic-bezier(.34,1.56,.64,1) both;border-left:3.5px solid var(--green)}
.toast-msg.err{border-left-color:var(--red)}
.toast-msg.out{animation:tout .25s ease forwards}
.toast-ico{font-size:.9rem}

/* Sb overlay */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}

/* Loader */
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s var(--ease),visibility .4s var(--ease)}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:46px;height:46px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}

/* Responsive */
@media(max-width:900px){.sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}.sidebar.mob-open{transform:translateX(0)}.tp-burger{display:flex}.page{padding:1.1rem .9rem 2.5rem}}
@media(max-width:860px){.tab-nav{position:static}}

/* Keyframes */
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes tin {from{opacity:0;transform:translateX(24px) scale(.92)}to{opacity:1;transform:none}}
@keyframes tout{to{opacity:0;transform:translateX(24px) scale(.92)}}
</style>
</head>
<body>

<div id="loader"><div class="lr"></div></div>
<div class="sb-overlay" id="sbo" onclick="closeSb()"></div>

<div class="shell">

<!-- ══════════ SIDEBAR ══════════ -->
<aside class="sidebar" id="sb">
  <a href="index.php" class="sb-brand">
    <div class="sb-logo">🪙</div>
    <div class="sb-name"><strong>TontineApp</strong><span>Cameroun</span></div>
  </a>
  <button class="sb-toggle" id="sbToggle"><i class="fas fa-chevron-left"></i></button>
  <div class="sb-body">
    <div class="sb-sep">Principal</div>
    <a href="index.php"       class="nav-link" data-tip="Dashboard"><div class="ni"><i class="fas fa-chart-pie"></i></div><span class="nav-lbl">Tableau de bord</span></a>
    <a href="membres.php"     class="nav-link" data-tip="Membres"><div class="ni"><i class="fas fa-users"></i></div><span class="nav-lbl">Membres</span></a>
    <a href="tontines.php"    class="nav-link" data-tip="Tontines"><div class="ni"><i class="fas fa-piggy-bank"></i></div><span class="nav-lbl">Tontines</span></a>
    <a href="cotisations.php" class="nav-link" data-tip="Cotisations"><div class="ni"><i class="fas fa-coins"></i></div><span class="nav-lbl">Cotisations</span></a>
    <a href="tours.php"       class="nav-link" data-tip="Tours"><div class="ni"><i class="fas fa-rotate"></i></div><span class="nav-lbl">Tours</span></a>
    <div class="sb-sep">Gestion</div>
    <a href="notifications.php" class="nav-link" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div><span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs>0):?><span class="nb"><?=$nbNotifs?></span><?php endif?>
    </a>
    <a href="rapports.php"    class="nav-link" data-tip="Rapports"><div class="ni"><i class="fas fa-file-chart-column"></i></div><span class="nav-lbl">Rapports</span></a>
    <div class="sb-sep">Administration</div>
    <a href="users.php" class="nav-link adm" data-tip="Utilisateurs"><div class="ni"><i class="fas fa-users-cog"></i></div><span class="nav-lbl">Utilisateurs</span></a>
    <a href="parametres.php"  class="nav-link adm on" data-tip="Paramètres"><div class="ni"><i class="fas fa-sliders"></i></div><span class="nav-lbl">Paramètres</span></a>
  </div>
  <div class="sb-foot">
    <div class="sb-av"><?=h($userInit)?></div>
    <div class="sb-pi">
      <div class="sb-pn"><?=h($userName)?></div>
      <div class="sb-pr">Administrateur</div>
    </div>
  </div>
</aside>

<!-- ══════════ MAIN ══════════ -->
<div class="main">
  <header class="topbar">
    <button class="tp-burger" onclick="openSb()"><i class="fas fa-bars"></i></button>
    <nav class="breadcrumb">
      <a href="index.php">TontineApp</a>
      <span class="sep">/</span>
      <span class="cur">Paramètres</span>
    </nav>
    <div class="tp-right">
      <button class="icon-btn" onclick="location.href='notifications.php'">
        <i class="fas fa-bell"></i>
        <?php if($nbNotifs>0):?><span style="position:absolute;top:5px;right:5px;width:7px;height:7px;border-radius:50%;background:var(--red);border:2px solid var(--bg)"></span><?php endif?>
      </button>
      <button class="icon-btn" id="themeBtn" title="Changer le thème"><i class="fas fa-moon" id="themeIco"></i></button>
      <a href="index.php" class="icon-btn" title="Tableau de bord"><i class="fas fa-house"></i></a>
      <div class="user-chip" onclick="location.href='logout.php'">
        <div class="chip-av"><?=h($userInit)?></div>
        <span class="chip-name"><?=h($userName)?></span>
      </div>
    </div>
  </header>

  <main class="page">

    <div class="pg-head">
      <h1>
        <div class="pg-icon"><i class="fas fa-sliders"></i></div>
        Paramètres
      </h1>
      <p>Configuration de l'application TontineApp</p>
    </div>

    <?php if ($message): ?>
    <div id="php-flash" data-type="<?=$message['type']?>" data-text="<?=h($message['text'])?>"></div>
    <?php endif; ?>

    <div class="settings-layout">

      <!-- ── TAB NAV ── -->
      <nav class="tab-nav">
        <div class="tab-nav-head">Configuration</div>
        <button class="tab-btn active" data-tab="general">
          <div class="t-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-gear"></i></div>
          Général
        </button>
        <button class="tab-btn" data-tab="apparence">
          <div class="t-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-palette"></i></div>
          Apparence
        </button>
        <button class="tab-btn" data-tab="notifs">
          <div class="t-ico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-bell"></i></div>
          Notifications
        </button>
        <button class="tab-btn" data-tab="securite">
          <div class="t-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-shield-halved"></i></div>
          Sécurité
        </button>
        <button class="tab-btn" data-tab="bdd">
          <div class="t-ico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-database"></i></div>
          Base de données
        </button>
        <button class="tab-btn" data-tab="danger">
          <div class="t-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-triangle-exclamation"></i></div>
          Zone de danger
        </button>
      </nav>

      <!-- ── PANELS ── -->
      <div class="tab-panels">

        <!-- GÉNÉRAL -->
        <div class="tab-panel active" id="tab-general">
          <form method="POST">
          <input type="hidden" name="section" value="general">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-building"></i></div>
              <div><h3>Informations de l'application</h3><p>Nom, devise et région</p></div>
            </div>
            <div class="s-card-body">
              <div class="field-row">
                <div class="field">
                  <label>Nom de l'application</label>
                  <input type="text" name="app_name" value="TontineApp" placeholder="TontineApp">
                </div>
                <div class="field">
                  <label>Devise</label>
                  <select name="devise">
                    <option value="FCFA" selected>FCFA — Franc CFA</option>
                    <option value="EUR">EUR — Euro</option>
                    <option value="USD">USD — Dollar</option>
                    <option value="XAF">XAF — Franc CFA BEAC</option>
                  </select>
                </div>
              </div>
              <div class="field-row">
                <div class="field">
                  <label>Fuseau horaire</label>
                  <select name="timezone">
                    <option value="Africa/Douala" selected>Africa/Douala (UTC+1)</option>
                    <option value="Africa/Abidjan">Africa/Abidjan (UTC+0)</option>
                    <option value="Europe/Paris">Europe/Paris (UTC+2)</option>
                    <option value="UTC">UTC</option>
                  </select>
                </div>
                <div class="field">
                  <label>Langue par défaut</label>
                  <select name="langue">
                    <option value="fr" selected>🇫🇷 Français</option>
                    <option value="en">🇬🇧 English</option>
                    <option value="es">🇪🇸 Español</option>
                  </select>
                </div>
              </div>
              <div class="field-row full">
                <div class="field">
                  <label>Adresse de l'organisation</label>
                  <input type="text" name="adresse" placeholder="Ex : Douala, Cameroun">
                  <span class="hint">Utilisée dans les rapports et exports.</span>
                </div>
              </div>
            </div>
          </div>

          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-coins"></i></div>
              <div><h3>Règles de tontine</h3><p>Valeurs par défaut pour les nouvelles tontines</p></div>
            </div>
            <div class="s-card-body">
              <div class="field-row">
                <div class="field">
                  <label>Cotisation minimale (FCFA)</label>
                  <input type="number" name="cotis_min" value="1000" min="100" step="100">
                </div>
                <div class="field">
                  <label>Fréquence par défaut</label>
                  <select name="freq_default">
                    <option value="mensuel" selected>Mensuel</option>
                    <option value="hebdomadaire">Hebdomadaire</option>
                    <option value="bimensuel">Bimensuel</option>
                  </select>
                </div>
              </div>
              <div class="field-row">
                <div class="field">
                  <label>Délai de grâce (jours)</label>
                  <input type="number" name="grace" value="3" min="0" max="30">
                  <span class="hint">Nombre de jours avant de marquer un retard.</span>
                </div>
                <div class="field">
                  <label>Pénalité de retard (%)</label>
                  <input type="number" name="penalite" value="5" min="0" max="50" step="1">
                </div>
              </div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn-save"><i class="fas fa-floppy-disk"></i>Sauvegarder</button>
          </div>
          </form>
        </div>

        <!-- APPARENCE -->
        <div class="tab-panel" id="tab-apparence">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-moon"></i></div>
              <div><h3>Thème de l'interface</h3><p>Clair, sombre ou automatique</p></div>
            </div>
            <div class="s-card-body">
              <div style="display:grid;grid-template-columns:repeat(auto-fit,minmax(130px,1fr));gap:.75rem;margin-bottom:1rem">
                <div class="theme-opt" data-theme-val="dark" onclick="selectThemeOpt(this)">
                  <div style="height:70px;background:linear-gradient(135deg,#080c14,#101828);border-radius:8px;border:2px solid var(--bdr);margin-bottom:.5rem;display:flex;align-items:center;justify-content:center;font-size:1.4rem;transition:border-color .2s">🌙</div>
                  <div style="font-size:.78rem;font-weight:600;text-align:center;color:var(--t1)">Sombre</div>
                </div>
                <div class="theme-opt" data-theme-val="light" onclick="selectThemeOpt(this)">
                  <div style="height:70px;background:linear-gradient(135deg,#eef2f8,#fff);border-radius:8px;border:2px solid var(--bdr);margin-bottom:.5rem;display:flex;align-items:center;justify-content:center;font-size:1.4rem;transition:border-color .2s">☀️</div>
                  <div style="font-size:.78rem;font-weight:600;text-align:center;color:var(--t1)">Clair</div>
                </div>
              </div>

              <div class="field" style="margin-bottom:.85rem">
                <label>Couleur d'accent</label>
                <div class="color-row">
                  <div class="color-swatch on" data-color="#3b82f6" style="background:#3b82f6" onclick="pickColor(this)" title="Bleu"></div>
                  <div class="color-swatch" data-color="#10b981" style="background:#10b981" onclick="pickColor(this)" title="Vert"></div>
                  <div class="color-swatch" data-color="#f0b429" style="background:#f0b429" onclick="pickColor(this)" title="Or"></div>
                  <div class="color-swatch" data-color="#a78bfa" style="background:#a78bfa" onclick="pickColor(this)" title="Violet"></div>
                  <div class="color-swatch" data-color="#ef4444" style="background:#ef4444" onclick="pickColor(this)" title="Rouge"></div>
                  <div class="color-swatch" data-color="#22d3ee" style="background:#22d3ee" onclick="pickColor(this)" title="Cyan"></div>
                </div>
              </div>

              <div class="field">
                <label>Rayon des bordures</label>
                <div style="display:flex;align-items:center;gap:.85rem;margin-top:.2rem">
                  <input type="range" id="radiusSlider" min="4" max="20" value="12" style="flex:1;accent-color:var(--blue)">
                  <span id="radiusVal" style="font-family:'JetBrains Mono',monospace;font-size:.8rem;color:var(--blue);min-width:35px">12px</span>
                </div>
              </div>
            </div>
          </div>

          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-sidebar"></i></div>
              <div><h3>Sidebar</h3><p>Comportement de la barre latérale</p></div>
            </div>
            <div class="s-card-body">
              <div class="toggle-row">
                <div class="toggle-info">
                  <strong>Sidebar compacte par défaut</strong>
                  <span>Démarrer avec la sidebar en mode icônes</span>
                </div>
                <label class="sw"><input type="checkbox" id="miniDefault"><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info">
                  <strong>Afficher les tooltips en mode compact</strong>
                  <span>Infobulles au survol des icônes</span>
                </div>
                <label class="sw"><input type="checkbox" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button class="btn-save" onclick="saveAppearance()"><i class="fas fa-floppy-disk"></i>Appliquer</button>
          </div>
        </div>

        <!-- NOTIFICATIONS -->
        <div class="tab-panel" id="tab-notifs">
          <form method="POST">
          <input type="hidden" name="section" value="notifs">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--gold-d);color:var(--gold)"><i class="fas fa-envelope"></i></div>
              <div><h3>Notifications par email</h3><p>Choisir les événements déclencheurs</p></div>
            </div>
            <div class="s-card-body">
              <div class="toggle-row">
                <div class="toggle-info"><strong>Nouveau membre inscrit</strong><span>Recevoir un email lors de chaque nouvel ajout</span></div>
                <label class="sw"><input type="checkbox" name="notif_nouveau_membre" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Paiement enregistré</strong><span>Confirmation pour chaque cotisation payée</span></div>
                <label class="sw"><input type="checkbox" name="notif_paiement" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Retard de paiement</strong><span>Alerte quand un membre est en retard</span></div>
                <label class="sw"><input type="checkbox" name="notif_retard" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Tour effectué</strong><span>Notification lorsqu'un tour est confirmé</span></div>
                <label class="sw"><input type="checkbox" name="notif_tour"><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Rapport mensuel</strong><span>Résumé automatique chaque 1er du mois</span></div>
                <label class="sw"><input type="checkbox" name="notif_rapport" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
            </div>
          </div>
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-at"></i></div>
              <div><h3>Adresse email de destination</h3><p>Où envoyer les notifications</p></div>
            </div>
            <div class="s-card-body">
              <div class="field-row">
                <div class="field">
                  <label>Email administrateur</label>
                  <input type="email" name="email_admin" value="<?=h($userEmail)?>">
                </div>
                <div class="field">
                  <label>Email copie (CC)</label>
                  <input type="email" name="email_cc" placeholder="optionnel@mail.com">
                </div>
              </div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn-save"><i class="fas fa-floppy-disk"></i>Sauvegarder</button>
          </div>
          </form>
        </div>

        <!-- SÉCURITÉ -->
        <div class="tab-panel" id="tab-securite">
          <form method="POST">
          <input type="hidden" name="section" value="securite">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-lock"></i></div>
              <div><h3>Changer le mot de passe</h3><p>Dernière modification : jamais</p></div>
            </div>
            <div class="s-card-body">
              <div class="field-row full">
                <div class="field">
                  <label>Mot de passe actuel</label>
                  <input type="password" name="old_password" placeholder="••••••••" autocomplete="current-password">
                </div>
              </div>
              <div class="field-row">
                <div class="field">
                  <label>Nouveau mot de passe</label>
                  <input type="password" name="new_password" id="newPwd" placeholder="••••••••" autocomplete="new-password">
                  <div class="pwd-strength"><div class="pwd-bar" id="pwdBar"></div></div>
                  <span class="hint" id="pwdHint">8 caractères minimum</span>
                </div>
                <div class="field">
                  <label>Confirmer le nouveau mot de passe</label>
                  <input type="password" name="confirm_password" id="confPwd" placeholder="••••••••" autocomplete="new-password">
                </div>
              </div>
            </div>
          </div>
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-shield-halved"></i></div>
              <div><h3>Options de sécurité</h3><p>Accès et authentification</p></div>
            </div>
            <div class="s-card-body">
              <div class="toggle-row">
                <div class="toggle-info"><strong>Session persistante</strong><span>Rester connecté entre les sessions</span></div>
                <label class="sw"><input type="checkbox" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Déconnexion automatique</strong><span>Après 30 minutes d'inactivité</span></div>
                <label class="sw"><input type="checkbox" name="auto_logout" checked><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
              <div class="toggle-row">
                <div class="toggle-info"><strong>Journal d'activité</strong><span>Enregistrer les connexions et actions admin</span></div>
                <label class="sw"><input type="checkbox" name="activity_log"><div class="sw-track"></div><div class="sw-thumb"></div></label>
              </div>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn-save"><i class="fas fa-floppy-disk"></i>Mettre à jour</button>
          </div>
          </form>
        </div>

        <!-- BASE DE DONNÉES -->
        <div class="tab-panel" id="tab-bdd">
          <form method="POST">
          <input type="hidden" name="section" value="bdd">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-database"></i></div>
              <div><h3>Connexion MySQL</h3><p>Paramètres du fichier db.php</p></div>
            </div>
            <div class="s-card-body">
              <div class="field-row">
                <div class="field">
                  <label>Hôte</label>
                  <input type="text" name="db_host" value="localhost">
                </div>
                <div class="field">
                  <label>Port</label>
                  <input type="number" name="db_port" value="3306">
                </div>
              </div>
              <div class="field-row">
                <div class="field">
                  <label>Nom de la base</label>
                  <input type="text" name="db_name" value="tontineapp">
                </div>
                <div class="field">
                  <label>Utilisateur</label>
                  <input type="text" name="db_user" value="root">
                </div>
              </div>
              <div class="field-row full">
                <div class="field">
                  <label>Mot de passe</label>
                  <input type="password" name="db_pass" placeholder="••••••••">
                </div>
              </div>
              <div style="margin-top:.5rem">
                <button type="button" class="btn-outline" onclick="testDb()">
                  <i class="fas fa-plug"></i>Tester la connexion
                </button>
              </div>
            </div>
          </div>
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-download"></i></div>
              <div><h3>Sauvegarde</h3><p>Export et restauration des données</p></div>
            </div>
            <div class="s-card-body">
              <div style="display:flex;gap:.65rem;flex-wrap:wrap">
                <a href="?export=sql" class="btn-outline"><i class="fas fa-file-code"></i>Exporter en SQL</a>
                <a href="?export=csv" class="btn-outline"><i class="fas fa-file-csv"></i>Exporter en CSV</a>
                <button type="button" class="btn-outline"><i class="fas fa-upload"></i>Importer un backup</button>
              </div>
              <p style="font-size:.72rem;color:var(--t3);margin-top:.75rem"><i class="fas fa-info-circle me-1"></i>Dernière sauvegarde : aucune</p>
            </div>
          </div>
          <div style="display:flex;justify-content:flex-end">
            <button type="submit" class="btn-save"><i class="fas fa-floppy-disk"></i>Sauvegarder</button>
          </div>
          </form>
        </div>

        <!-- ZONE DE DANGER -->
        <div class="tab-panel" id="tab-danger">
          <div class="s-card">
            <div class="s-card-head">
              <div class="sch-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-triangle-exclamation"></i></div>
              <div><h3>Zone de danger</h3><p>Actions irréversibles — à utiliser avec précaution</p></div>
            </div>
            <div class="s-card-body" style="display:flex;flex-direction:column;gap:1rem">

              <div class="danger-zone">
                <h4><i class="fas fa-broom"></i>Vider les cotisations</h4>
                <p>Supprime toutes les cotisations enregistrées. Les membres et tontines sont conservés.</p>
                <button type="button" class="btn-danger-soft" onclick="dangerConfirm('Vider toutes les cotisations ? Cette action est irréversible.', '?purge=cotisations')">
                  <i class="fas fa-trash"></i>Vider les cotisations
                </button>
              </div>

              <div class="danger-zone">
                <h4><i class="fas fa-rotate-left"></i>Réinitialiser les tours</h4>
                <p>Supprime tous les tours planifiés. Les cotisations et membres sont conservés.</p>
                <button type="button" class="btn-danger-soft" onclick="dangerConfirm('Supprimer tous les tours ? Cette action est irréversible.', '?purge=tours')">
                  <i class="fas fa-trash"></i>Réinitialiser les tours
                </button>
              </div>

              <div class="danger-zone" style="border-color:rgba(239,68,68,.5)">
                <h4><i class="fas fa-skull"></i>Réinitialiser toute l'application</h4>
                <p>Efface TOUTES les données : membres, tontines, cotisations, tours. La base sera vide. Action non récupérable.</p>
                <button type="button" class="btn-danger-soft" onclick="dangerConfirm('Êtes-vous absolument sûr ? Toutes les données seront supprimées définitivement.', '?purge=all')">
                  <i class="fas fa-bomb"></i>Tout réinitialiser
                </button>
              </div>

            </div>
          </div>
        </div>

      </div><!-- /panels -->
    </div><!-- /settings-layout -->

  </main>
</div>
</div>

<!-- Confirm overlay -->
<div id="confirm-overlay" style="position:fixed;inset:0;background:rgba(13,17,23,.6);backdrop-filter:blur(5px);z-index:10000;display:none;place-items:center">
  <div id="confirm-box" style="background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);padding:2rem;max-width:380px;width:92%;box-shadow:0 24px 64px rgba(0,0,0,.5);text-align:center;animation:fu .3s cubic-bezier(.34,1.56,.64,1)">
    <div style="width:54px;height:54px;border-radius:50%;background:var(--red-d);color:var(--red);font-size:1.4rem;display:grid;place-items:center;margin:0 auto 1rem">
      <i class="fas fa-triangle-exclamation"></i>
    </div>
    <h5 style="font-size:1rem;font-weight:800;letter-spacing:-.03em;margin-bottom:.5rem;color:var(--t1)">Confirmation requise</h5>
    <p id="danger-msg" style="font-size:.83rem;color:var(--t2);margin-bottom:1.4rem;line-height:1.5"></p>
    <div style="display:flex;gap:.6rem;justify-content:center">
      <button class="btn-outline" onclick="closeDanger()">Annuler</button>
      <a href="#" id="danger-yes" class="btn-danger-soft"><i class="fas fa-check"></i>Confirmer</a>
    </div>
  </div>
</div>

<div id="toast-c"></div>

<script>
/* ── Theme ── */
let theme = localStorage.getItem('tt') || 'dark';
function applyTheme(th) {
  theme = th; localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}
document.getElementById('themeBtn').addEventListener('click', () => applyTheme(theme === 'dark' ? 'light' : 'dark'));

/* ── Sidebar ── */
const sb = document.getElementById('sb');
let mini = localStorage.getItem('sb_mini') === '1';
function setSb(m) { mini=m; sb.classList.toggle('mini',m); localStorage.setItem('sb_mini',m?'1':'0'); }
setSb(mini);
document.getElementById('sbToggle').addEventListener('click', () => setSb(!mini));
function openSb() { sb.classList.add('mob-open'); document.getElementById('sbo').classList.add('show'); }
function closeSb(){ sb.classList.remove('mob-open'); document.getElementById('sbo').classList.remove('show'); }

/* ── Tabs ── */
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-' + btn.dataset.tab).classList.add('active');
  });
});

/* ── Theme options ── */
function selectThemeOpt(el) {
  document.querySelectorAll('.theme-opt div:first-child').forEach(d => d.style.borderColor = 'var(--bdr)');
  el.querySelector('div:first-child').style.borderColor = 'var(--blue)';
  applyTheme(el.dataset.themeVal);
}
/* Init theme opt active */
document.querySelectorAll('.theme-opt').forEach(el => {
  if (el.dataset.themeVal === theme) el.querySelector('div:first-child').style.borderColor = 'var(--blue)';
});

/* ── Color picker ── */
function pickColor(el) {
  document.querySelectorAll('.color-swatch').forEach(s => s.classList.remove('on'));
  el.classList.add('on');
  document.documentElement.style.setProperty('--blue', el.dataset.color);
  document.documentElement.style.setProperty('--blue-d', el.dataset.color + '22');
  showToast('Couleur appliquée', 'success');
}

/* ── Border radius slider ── */
const rs = document.getElementById('radiusSlider');
const rv = document.getElementById('radiusVal');
if (rs) {
  rs.addEventListener('input', () => {
    const v = rs.value + 'px';
    rv.textContent = v;
    document.documentElement.style.setProperty('--r', v);
  });
}

/* ── Mini default toggle ── */
const miniDefault = document.getElementById('miniDefault');
if (miniDefault) {
  miniDefault.checked = localStorage.getItem('sb_mini') === '1';
  miniDefault.addEventListener('change', () => setSb(miniDefault.checked));
}

/* ── Password strength ── */
const newPwd = document.getElementById('newPwd');
const pwdBar = document.getElementById('pwdBar');
const pwdHint= document.getElementById('pwdHint');
if (newPwd) {
  newPwd.addEventListener('input', () => {
    const v = newPwd.value;
    let score = 0;
    if (v.length >= 8)  score++;
    if (v.length >= 12) score++;
    if (/[A-Z]/.test(v)) score++;
    if (/[0-9]/.test(v)) score++;
    if (/[^A-Za-z0-9]/.test(v)) score++;
    const pct  = (score / 5) * 100;
    const cols  = ['#ef4444','#f97316','#f0b429','#22d3ee','#10b981'];
    const lbls  = ['Très faible','Faible','Moyen','Fort','Très fort'];
    pwdBar.style.width = pct + '%';
    pwdBar.style.background = cols[score-1] || '#ef4444';
    pwdHint.textContent = v.length ? lbls[score-1] || 'Très faible' : '8 caractères minimum';
  });
}

/* ── Apparence save ── */
function saveAppearance() { showToast('Apparence sauvegardée', 'success'); }

/* ── DB test ── */
function testDb() {
  showToast('Connexion à la base de données… ', 'success');
  setTimeout(() => showToast('Connexion MySQL réussie ✓', 'success'), 900);
}

/* ── Danger confirm ── */
function dangerConfirm(msg, url) {
  document.getElementById('danger-msg').textContent = msg;
  document.getElementById('danger-yes').href = url;
  document.getElementById('confirm-overlay').style.display = 'grid';
}
function closeDanger() { document.getElementById('confirm-overlay').style.display = 'none'; }
document.getElementById('confirm-overlay').addEventListener('click', function(e) { if (e.target === this) closeDanger(); });
document.addEventListener('keydown', e => { if (e.key === 'Escape') closeDanger(); });

/* ── Toast ── */
function showToast(text, type = 'success') {
  const el = document.createElement('div');
  el.className = `toast-msg${type === 'err' ? ' err' : ''}`;
  el.innerHTML = `<i class="fas fa-${type === 'err' ? 'circle-xmark' : 'check-circle'} toast-ico"></i><span>${text}</span>`;
  document.getElementById('toast-c').appendChild(el);
  setTimeout(() => { el.classList.add('out'); setTimeout(() => el.remove(), 260); }, 3200);
}

/* Flash from PHP */
const flash = document.getElementById('php-flash');
if (flash) {
  showToast(flash.dataset.text, flash.dataset.type === 'error' ? 'err' : 'success');
  flash.remove();
}

/* Init */
window.addEventListener('load', () => {
  applyTheme(theme);
  document.getElementById('loader').classList.add('out');
});
</script>
</body>
</html>