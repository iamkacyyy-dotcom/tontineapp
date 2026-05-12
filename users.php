<?php
// ═══════════════════════════════════════════════════════════
//  users.php  —  Gestion des utilisateurs (Admin only)
// ═══════════════════════════════════════════════════════════
session_start();
require_once 'db.php';

// ── Auth guard ─────────────────────────────────────────────
$isAdmin  = isset($_SESSION['user']) && $_SESSION['user']['role'] === 'admin';
if (!$isAdmin) { header('Location: index.php'); exit; }

$db       = getDB();
$userName = $_SESSION['user']['prenom'] ?? 'Admin';
$userEmail= $_SESSION['user']['email']  ?? '';
$userInit = strtoupper(substr($userName, 0, 1));
$flash    = null;

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function fmt($n): string { return number_format((float)$n, 0, ',', ' ') . ' F'; }

// ── AJOUTER ────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'add') {
    $mid   = (int)$_POST['membre_id'];
    $email = trim($_POST['email']);
    $pass  = $_POST['password'];
    $role  = in_array($_POST['role'], ['admin','membre']) ? $_POST['role'] : 'membre';

    if (!$mid || !$email || !$pass) {
        $flash = ['type'=>'danger','text'=>'Tous les champs obligatoires doivent être remplis.'];
    } else {
        $check = $db->prepare("SELECT id FROM users WHERE email=?");
        $check->bind_param('s', $email);
        $check->execute();
        if ($check->get_result()->num_rows > 0) {
            $flash = ['type'=>'danger','text'=>'Cet email est déjà utilisé.'];
        } else {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $stmt = $db->prepare("INSERT INTO users (membre_id,email,password_hash,role) VALUES (?,?,?,?)");
            $stmt->bind_param('isss', $mid, $email, $hash, $role);
            $stmt->execute();
            $flash = ['type'=>'success','text'=>'Utilisateur créé avec succès.'];
        }
    }
}

// ── MODIFIER ───────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'edit') {
    $uid   = (int)$_POST['id'];
    $email = trim($_POST['email']);
    $role  = in_array($_POST['role'], ['admin','membre']) ? $_POST['role'] : 'membre';
    $pass  = $_POST['password'];

    if ($pass) {
        $hash = password_hash($pass, PASSWORD_BCRYPT);
        $stmt = $db->prepare("UPDATE users SET email=?,role=?,password_hash=? WHERE id=?");
        $stmt->bind_param('sssi', $email, $role, $hash, $uid);
    } else {
        $stmt = $db->prepare("UPDATE users SET email=?,role=? WHERE id=?");
        $stmt->bind_param('ssi', $email, $role, $uid);
    }
    $stmt->execute();
    $flash = ['type'=>'success','text'=>'Utilisateur mis à jour.'];
}

// ── SUPPRIMER ──────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'delete') {
    $uid = (int)$_POST['id'];
    // Empêcher l'admin de se supprimer lui-même
    if ($uid === (int)($_SESSION['user']['id'] ?? 0)) {
        $flash = ['type'=>'danger','text'=>'Vous ne pouvez pas supprimer votre propre compte.'];
    } else {
        $db->query("DELETE FROM users WHERE id=$uid");
        $flash = ['type'=>'warning','text'=>'Utilisateur supprimé.'];
    }
}

// ── TOGGLE STATUT MEMBRE ───────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_statut') {
    $mid    = (int)$_POST['membre_id'];
    $statut = $_POST['statut'] === 'actif' ? 'inactif' : 'actif';
    $db->query("UPDATE membres SET statut='$statut' WHERE id=$mid");
    $flash = ['type'=>'success','text'=>'Statut mis à jour.'];
}

// ── Données ─────────────────────────────────────────────────
$search = trim($_GET['q'] ?? '');
$roleF  = trim($_GET['role'] ?? '');
$where  = "WHERE 1=1";
if ($search)  $where .= " AND (m.nom LIKE '%".addslashes($search)."%' OR m.prenom LIKE '%".addslashes($search)."%' OR u.email LIKE '%".addslashes($search)."%')";
if ($roleF)   $where .= " AND u.role='".addslashes($roleF)."'";

$users = $db->query("
    SELECT u.id, u.email, u.role, u.last_login, u.created_at,
           m.id as membre_id, m.nom, m.prenom, m.telephone, m.statut as statut_membre
    FROM users u
    JOIN membres m ON u.membre_id = m.id
    $where
    ORDER BY u.role DESC, m.nom ASC
");
$userRows = [];
while ($r = $users->fetch_assoc()) $userRows[] = $r;

// Membres sans compte (pour le formulaire d'ajout)
$libres = $db->query("
    SELECT m.id, m.nom, m.prenom FROM membres m
    WHERE m.id NOT IN (SELECT membre_id FROM users) AND m.statut='actif'
    ORDER BY m.nom ASC
");
$libresRows = [];
while ($r = $libres->fetch_assoc()) $libresRows[] = $r;

// Stats rapides
$nbAdmin  = (int)$db->query("SELECT COUNT(*) n FROM users WHERE role='admin'")->fetch_assoc()['n'];
$nbMembre = (int)$db->query("SELECT COUNT(*) n FROM users WHERE role='membre'")->fetch_assoc()['n'];
$nbTotal  = $nbAdmin + $nbMembre;
$nbInactif= (int)$db->query("SELECT COUNT(*) n FROM membres m JOIN users u ON u.membre_id=m.id WHERE m.statut='inactif'")->fetch_assoc()['n'];
$nbNotifs = (int)($db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'] ?? 0);

$avColors = ['#3b82f6','#a78bfa','#10b981','#f0b429','#ef4444','#22d3ee','#f97316','#ec4899'];
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark" data-lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Utilisateurs</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ════════════════════════════════════════
   TOKENS — identiques au dashboard
════════════════════════════════════════ */
:root{
  --sb-w:258px;--sb-mini:66px;--top-h:62px;
  --bg:#080c14;--bg-sb:#0c1220;--bg-sb-sec:rgba(255,255,255,.032);
  --bg-card:#101828;--bg-input:#141f31;--bg-hover:rgba(255,255,255,.042);
  --bdr:rgba(255,255,255,.072);--bdr-md:rgba(255,255,255,.13);
  --sb-text:#8b9cb5;--sb-text-on:#f1f5f9;--sb-sep:#2e3e54;
  --gold:#f0b429;--gold-d:rgba(240,180,41,.14);
  --blue:#3b82f6;--blue-d:rgba(59,130,246,.14);
  --green:#10b981;--green-d:rgba(16,185,129,.14);
  --red:#ef4444;--red-d:rgba(239,68,68,.14);
  --purple:#a78bfa;--purple-d:rgba(167,139,250,.14);
  --cyan:#22d3ee;--cyan-d:rgba(34,211,238,.14);
  --t1:#f1f5f9;--t2:#8b9cb5;--t3:#4b5e78;
  --r:12px;--r-sm:8px;
  --ease:cubic-bezier(.4,0,.2,1);--dur:.26s;
}
[data-theme="light"]{
  --bg:#eef2f8;--bg-sb:#ffffff;--bg-sb-sec:rgba(0,0,0,.028);
  --bg-card:#ffffff;--bg-input:#f3f6fb;--bg-hover:rgba(0,0,0,.038);
  --bdr:rgba(0,0,0,.09);--bdr-md:rgba(0,0,0,.15);
  --sb-text:#64748b;--sb-text-on:#0f172a;--sb-sep:#e2e8f0;
  --t1:#0f172a;--t2:#475569;--t3:#94a3b8;
  --gold-d:rgba(240,180,41,.11);--blue-d:rgba(59,130,246,.1);
  --green-d:rgba(16,185,129,.1);--red-d:rgba(239,68,68,.1);
  --purple-d:rgba(167,139,250,.11);--cyan-d:rgba(34,211,238,.1);
}

*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;font-family:'Sora',sans-serif}
body{background:var(--bg);color:var(--t1);overflow:hidden;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
a{text-decoration:none;color:inherit}
button{font-family:'Sora',sans-serif}
::-webkit-scrollbar{width:4px;height:4px}
::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════ SHELL ════ */
.shell{display:flex;height:100vh;overflow:hidden}

/* ════ SIDEBAR ════ */
.sidebar{
  width:var(--sb-w);min-width:var(--sb-w);background:var(--bg-sb);
  border-right:1px solid var(--bdr);display:flex;flex-direction:column;
  height:100vh;position:relative;z-index:200;overflow:hidden;
  transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),
             transform var(--dur) var(--ease),background var(--dur) var(--ease),
             border-color var(--dur) var(--ease);
}
.sidebar.mini{width:var(--sb-mini);min-width:var(--sb-mini)}
.sb-brand{height:var(--top-h);display:flex;align-items:center;gap:.85rem;padding:0 1.15rem;
  border-bottom:1px solid var(--bdr);flex-shrink:0;overflow:hidden;
  transition:border-color var(--dur) var(--ease)}
.sb-logo{width:36px;height:36px;border-radius:10px;flex-shrink:0;
  background:linear-gradient(135deg,var(--gold) 0%,#f97316 100%);
  display:flex;align-items:center;justify-content:center;
  font-size:1.1rem;box-shadow:0 4px 16px rgba(240,180,41,.28)}
.sb-name{overflow:hidden;transition:opacity var(--dur) var(--ease),width var(--dur) var(--ease)}
.sb-name strong{display:block;font-size:.95rem;font-weight:800;letter-spacing:-.03em;white-space:nowrap;color:var(--sb-text-on);transition:color var(--dur) var(--ease)}
.sb-name span{display:block;font-size:.64rem;color:var(--gold);font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.sidebar.mini .sb-name{opacity:0;width:0}
.sb-toggle{position:absolute;top:calc(var(--top-h)/2);right:-13px;transform:translateY(-50%);
  width:26px;height:26px;border-radius:50%;background:var(--bg-card);border:1px solid var(--bdr-md);
  color:var(--t2);cursor:pointer;font-size:.62rem;display:flex;align-items:center;justify-content:center;
  transition:all var(--dur) var(--ease);z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.25)}
.sb-toggle:hover{background:var(--blue);color:#fff;border-color:var(--blue)}
.sidebar.mini .sb-toggle i{transform:rotate(180deg)}
.sb-body{flex:1;overflow-y:auto;overflow-x:hidden;padding:.75rem 0}
.sb-body::-webkit-scrollbar{width:3px}
.sb-sep{font-size:.6rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;
  color:var(--sb-sep);padding:.55rem 1.2rem .25rem;white-space:nowrap;
  transition:opacity var(--dur) var(--ease),color var(--dur) var(--ease)}
.sidebar.mini .sb-sep{opacity:0}
.nav-link{display:flex;align-items:center;gap:.8rem;padding:.58rem 1rem;margin:.06rem .5rem;
  border-radius:var(--r-sm);color:var(--sb-text);font-size:.82rem;font-weight:500;
  white-space:nowrap;overflow:hidden;position:relative;
  transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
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
.nb{background:var(--red);color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0;transition:opacity var(--dur) var(--ease)}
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

/* ════ MAIN + TOPBAR ════ */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}
.topbar{height:var(--top-h);min-height:var(--top-h);background:rgba(8,12,20,.88);border-bottom:1px solid var(--bdr);backdrop-filter:blur(14px);-webkit-backdrop-filter:blur(14px);display:flex;align-items:center;gap:.7rem;padding:0 1.5rem;z-index:100;flex-shrink:0;transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease)}
[data-theme="light"] .topbar{background:rgba(238,242,248,.9)}
.tp-burger{display:none;width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.95rem;align-items:center;justify-content:center;transition:all var(--dur) var(--ease)}
.tp-burger:hover{background:var(--bg-hover);color:var(--t1)}
.breadcrumb{display:flex;align-items:center;gap:.4rem;font-size:.78rem;color:var(--t2);flex-shrink:0}
.breadcrumb a{color:var(--t2);transition:color .2s}
.breadcrumb a:hover{color:var(--t1)}
.breadcrumb .cur{color:var(--t1);font-weight:700}
.breadcrumb .sep{color:var(--t3)}
.tp-search{flex:1;max-width:320px;margin:0 auto;position:relative}
.tp-search input{width:100%;background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:999px;padding:.4rem 1rem .4rem 2.3rem;font-size:.79rem;font-family:'Sora',sans-serif;outline:none;transition:border-color .2s,box-shadow .2s}
.tp-search input::placeholder{color:var(--t3)}
.tp-search input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.tp-search .si{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:var(--t3);font-size:.76rem;pointer-events:none}
.tp-right{display:flex;align-items:center;gap:.45rem;margin-left:auto}
.icon-btn{width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.88rem;display:flex;align-items:center;justify-content:center;position:relative;transition:all var(--dur) var(--ease)}
.icon-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.ndot{position:absolute;top:5px;right:5px;width:7px;height:7px;border-radius:50%;background:var(--red);border:2px solid var(--bg);animation:ndot-pulse 2s ease infinite}
@keyframes ndot-pulse{0%,100%{box-shadow:0 0 0 0 rgba(239,68,68,.4)}50%{box-shadow:0 0 0 4px rgba(239,68,68,0)}}
.lang-wrap{position:relative}
.lang-btn{display:flex;align-items:center;gap:.3rem;background:none;border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:0 .7rem;height:36px;font-size:.75rem;font-weight:700;cursor:pointer;transition:all var(--dur) var(--ease)}
.lang-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.lang-dd{position:absolute;top:calc(100% + .45rem);right:0;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);min-width:145px;overflow:hidden;box-shadow:0 18px 52px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-5px);transition:all .2s var(--ease);z-index:999}
.lang-dd.open{opacity:1;visibility:visible;transform:translateY(0)}
.lang-opt{display:flex;align-items:center;gap:.6rem;padding:.58rem 1rem;font-size:.79rem;font-weight:500;cursor:pointer;color:var(--t2);transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.lang-opt:hover{background:var(--bg-hover);color:var(--t1)}
.lang-opt.on{color:var(--blue);font-weight:700}
.user-wrap{position:relative}
.user-chip{display:flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.25rem .7rem .25rem .25rem;cursor:pointer;transition:border-color var(--dur) var(--ease),background var(--dur) var(--ease);user-select:none}
.user-chip:hover{border-color:var(--bdr-md);background:var(--bg-hover)}
.user-chip.open{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.chip-av{width:27px;height:27px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;color:#fff;flex-shrink:0}
.chip-name{font-size:.76rem;font-weight:700;color:var(--t1)}
.chip-caret{font-size:.52rem;color:var(--t3);margin-left:.1rem;transition:transform var(--dur) var(--ease)}
.user-chip.open .chip-caret{transform:rotate(180deg)}
.user-dd{position:absolute;top:calc(100% + .5rem);right:0;width:230px;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);overflow:hidden;box-shadow:0 20px 55px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-6px) scale(.98);transform-origin:top right;transition:all .22s var(--ease);z-index:1000}
.user-dd.open{opacity:1;visibility:visible;transform:translateY(0) scale(1)}
.udd-head{padding:.85rem 1rem;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(167,139,250,.06));border-bottom:1px solid var(--bdr)}
.udd-av-wrap{display:flex;align-items:center;gap:.65rem;margin-bottom:.4rem}
.udd-av{width:38px;height:38px;border-radius:10px;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.88rem;font-weight:700;color:#fff;box-shadow:0 4px 14px rgba(59,130,246,.3);flex-shrink:0}
.udd-name{font-size:.86rem;font-weight:700;color:var(--t1)}
.udd-email{font-size:.7rem;color:var(--t3);margin-top:.06rem;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:140px}
.udd-role-badge{display:inline-flex;align-items:center;gap:.3rem;background:var(--purple-d);color:var(--purple);border-radius:999px;padding:.15rem .55rem;font-size:.64rem;font-weight:700}
.udd-menu{padding:.35rem 0}
.udd-item{display:flex;align-items:center;gap:.65rem;padding:.6rem 1rem;font-size:.8rem;font-weight:500;color:var(--t2);cursor:pointer;transition:background var(--dur) var(--ease),color var(--dur) var(--ease)}
.udd-item:hover{background:var(--bg-hover);color:var(--t1)}
.udd-item .udd-ico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem;flex-shrink:0;transition:background var(--dur) var(--ease)}
.udd-item:hover .udd-ico{background:var(--bg-sb-sec)}
.udd-item.danger{color:var(--red)}
.udd-item.danger:hover{background:var(--red-d)}
.udd-item.danger .udd-ico{color:var(--red)}
.udd-sep{height:1px;background:var(--bdr);margin:.25rem 0}

/* ════ PAGE ════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 2.5rem;scroll-behavior:smooth}
.page::-webkit-scrollbar{width:4px}
.page::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ── Heading ── */
.pg-head{display:flex;align-items:flex-start;justify-content:space-between;flex-wrap:wrap;gap:1rem;margin-bottom:1.6rem;animation:fsd .5s var(--ease) both}
.pg-head h1{font-size:clamp(1.3rem,2.4vw,1.65rem);font-weight:800;letter-spacing:-.04em;display:flex;align-items:center;gap:.6rem}
.pg-head p{font-size:.82rem;color:var(--t2);margin-top:.28rem}

/* ── Stat strip ── */
.stats-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(175px,1fr));gap:.85rem;margin-bottom:1.4rem}
.stat-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);padding:1.1rem 1.25rem;position:relative;overflow:hidden;display:flex;align-items:center;gap:.9rem;opacity:0;transform:translateY(16px);transition:opacity .4s var(--ease),transform .4s var(--ease),box-shadow .3s var(--ease),border-color .3s var(--ease),background var(--dur) var(--ease)}
.stat-card.in{opacity:1;transform:translateY(0)}
.stat-card:hover{box-shadow:0 10px 32px rgba(0,0,0,.18);border-color:var(--bdr-md);transform:translateY(-2px)!important}
.stat-card::after{content:'';position:absolute;bottom:0;left:0;right:0;height:2px;background:var(--ca,var(--blue));transform:scaleX(0);transform-origin:left;transition:transform .38s var(--ease)}
.stat-card:hover::after{transform:scaleX(1)}
.stat-ico{width:42px;height:42px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:1rem;flex-shrink:0;transition:transform .3s ease}
.stat-card:hover .stat-ico{transform:scale(1.1) rotate(-6deg)}
.stat-val{font-size:1.6rem;font-weight:800;font-family:'JetBrains Mono',monospace;line-height:1;letter-spacing:-.04em;color:var(--t1)}
.stat-lbl{font-size:.73rem;color:var(--t2);margin-top:.22rem}

/* ── Filter bar ── */
.filter-bar{display:flex;align-items:center;gap:.6rem;flex-wrap:wrap;margin-bottom:1.2rem;padding:.8rem 1.1rem;background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);animation:fu .45s var(--ease) .1s both;transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease)}
.f-input{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.38rem .8rem;font-size:.79rem;outline:none;font-family:'Sora',sans-serif;transition:border-color .2s}
.f-input:focus{border-color:var(--blue)}
.f-search{width:240px;padding-left:2.1rem}
.f-wrap{position:relative}
.f-wrap .f-ico{position:absolute;left:.7rem;top:50%;transform:translateY(-50%);color:var(--t3);font-size:.74rem;pointer-events:none}
.f-select{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.38rem .7rem;font-size:.77rem;outline:none;font-family:'Sora',sans-serif;cursor:pointer}
.filter-count{font-size:.76rem;color:var(--t2);margin-left:auto}

/* ── Users table card ── */
.table-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);overflow:hidden;animation:fu .45s var(--ease) .2s both;transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease)}
.card-header{display:flex;align-items:center;justify-content:space-between;padding:.9rem 1.2rem;border-bottom:1px solid var(--bdr);transition:border-color var(--dur) var(--ease)}
.card-title{display:flex;align-items:center;gap:.5rem;font-size:.86rem;font-weight:700;color:var(--t1)}
.cico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem}

/* ── Table ── */
.dtbl{width:100%;border-collapse:collapse;font-size:.81rem}
.dtbl thead tr{background:rgba(255,255,255,.025)}
[data-theme="light"] .dtbl thead tr{background:rgba(0,0,0,.022)}
.dtbl th{padding:.65rem 1.1rem;text-align:left;color:var(--t3);font-weight:700;font-size:.67rem;letter-spacing:.08em;text-transform:uppercase;border-bottom:1px solid var(--bdr);white-space:nowrap;cursor:pointer;user-select:none;transition:color .2s}
.dtbl th:hover{color:var(--t1)}
.dtbl th .sort-ico{margin-left:.3rem;opacity:.4;font-size:.6rem}
.dtbl th.sorted .sort-ico{opacity:1;color:var(--blue)}
.dtbl td{padding:.82rem 1.1rem;border-bottom:1px solid rgba(255,255,255,.033);color:var(--t1);vertical-align:middle}
[data-theme="light"] .dtbl td{border-bottom-color:rgba(0,0,0,.04)}
.dtbl tbody tr{transition:opacity .3s var(--ease),transform .3s var(--ease),background .2s;opacity:0;transform:translateX(-6px)}
.dtbl tbody tr.in{opacity:1;transform:translateX(0)}
.dtbl tbody tr:hover{background:var(--bg-hover)}
.dtbl tbody tr:last-child td{border-bottom:none}
.mono{font-family:'JetBrains Mono',monospace;font-size:.74rem;color:var(--t2)}

/* ── User cell ── */
.user-cell{display:flex;align-items:center;gap:.65rem}
.u-av{width:34px;height:34px;border-radius:10px;display:flex;align-items:center;justify-content:center;font-size:.76rem;font-weight:700;color:#fff;flex-shrink:0}

/* ── Badges ── */
.bdg{display:inline-flex;align-items:center;gap:.26rem;padding:.2rem .58rem;border-radius:999px;font-size:.68rem;font-weight:700;letter-spacing:.03em;white-space:nowrap}
.bdg-dot{width:5px;height:5px;border-radius:50%;background:currentColor;animation:blink 1.6s ease infinite}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.bdg.admin{background:var(--purple-d);color:var(--purple)}
.bdg.membre{background:var(--blue-d);color:var(--blue)}
.bdg.actif{background:var(--green-d);color:var(--green)}
.bdg.inactif{background:var(--red-d);color:var(--red)}

/* ── Action buttons ── */
.act-btns{display:flex;gap:.3rem;align-items:center}
.act-btn{width:30px;height:30px;border-radius:7px;border:1px solid var(--bdr);background:none;color:var(--t2);cursor:pointer;font-size:.76rem;display:flex;align-items:center;justify-content:center;transition:all .2s var(--ease)}
.act-btn:hover.e{border-color:var(--blue);background:var(--blue-d);color:var(--blue)}
.act-btn:hover.d{border-color:var(--red);background:var(--red-d);color:var(--red)}
.act-btn:hover.t{border-color:var(--green);background:var(--green-d);color:var(--green)}

/* ── Pagination ── */
.pg-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.45rem;padding:.75rem 1.1rem;border-top:1px solid var(--bdr);font-size:.73rem;color:var(--t2);transition:border-color var(--dur) var(--ease)}
.pg-btns{display:flex;gap:.3rem}
.pg-btn{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:6px;padding:.22rem .58rem;font-size:.71rem;cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s var(--ease)}
.pg-btn:hover,.pg-btn.on{background:var(--blue);color:#fff;border-color:var(--blue)}
.pg-btn:disabled{opacity:.3;cursor:not-allowed}

/* ── Primary button ── */
.btn-primary{display:inline-flex;align-items:center;gap:.38rem;background:var(--blue);color:#fff;border:none;border-radius:var(--r-sm);padding:.46rem .95rem;font-size:.78rem;font-weight:700;cursor:pointer;text-decoration:none;transition:all .2s var(--ease);font-family:'Sora',sans-serif}
.btn-primary:hover{background:#2563eb;transform:translateY(-1px);box-shadow:0 4px 16px rgba(59,130,246,.35);color:#fff}
.btn-primary.purple{background:var(--purple)}
.btn-primary.purple:hover{background:#8b5cf6;box-shadow:0 4px 16px rgba(167,139,250,.35)}
.btn-primary.green{background:var(--green)}
.btn-primary.green:hover{background:#059669;box-shadow:0 4px 16px rgba(16,185,129,.35)}

/* ── Flash ── */
.flash{display:flex;align-items:center;gap:.65rem;padding:.8rem 1rem;border-radius:var(--r-sm);font-size:.83rem;margin-bottom:1.25rem;animation:fsd .4s ease both;position:relative}
.flash.success{background:var(--green-d);border:1px solid rgba(16,185,129,.25);color:var(--green)}
.flash.danger {background:var(--red-d);  border:1px solid rgba(239,68,68,.25); color:var(--red)}
.flash.warning{background:var(--gold-d); border:1px solid rgba(240,180,41,.25); color:var(--gold)}
.flash-close{margin-left:auto;background:none;border:none;color:currentColor;cursor:pointer;opacity:.6;font-size:.85rem}
.flash-close:hover{opacity:1}

/* ════ MODAL ════ */
.modal-overlay{position:fixed;inset:0;background:rgba(0,0,0,.65);backdrop-filter:blur(4px);z-index:800;display:none;align-items:center;justify-content:center;padding:1rem}
.modal-overlay.open{display:flex}
.modal{background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:calc(var(--r) + 2px);width:100%;max-width:500px;overflow:hidden;box-shadow:0 24px 64px rgba(0,0,0,.5);animation:modalIn .3s cubic-bezier(.34,1.56,.64,1);transition:background var(--dur) var(--ease),border-color var(--dur) var(--ease)}
@keyframes modalIn{from{opacity:0;transform:scale(.9) translateY(-10px)}to{opacity:1;transform:none}}
.modal-header{display:flex;align-items:center;justify-content:space-between;padding:1.1rem 1.3rem;border-bottom:1px solid var(--bdr);transition:border-color var(--dur) var(--ease)}
.modal-title{font-size:.95rem;font-weight:800;color:var(--t1);display:flex;align-items:center;gap:.5rem}
.modal-close{width:30px;height:30px;border-radius:7px;background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.8rem;display:flex;align-items:center;justify-content:center;transition:all .2s var(--ease)}
.modal-close:hover{background:var(--red-d);border-color:var(--red);color:var(--red)}
.modal-body{padding:1.3rem}
.modal-footer{padding:.9rem 1.3rem;border-top:1px solid var(--bdr);display:flex;align-items:center;justify-content:flex-end;gap:.5rem;transition:border-color var(--dur) var(--ease)}

/* ── Form ── */
.form-grid{display:grid;grid-template-columns:1fr 1fr;gap:.85rem}
.form-grid.full{grid-template-columns:1fr}
.form-group{display:flex;flex-direction:column;gap:.3rem}
.form-group.span2{grid-column:1/-1}
.form-label{font-size:.73rem;font-weight:700;letter-spacing:.05em;text-transform:uppercase;color:var(--t3)}
.form-input{background:var(--bg-input);border:1.5px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.55rem .82rem;font-size:.86rem;outline:none;font-family:'Sora',sans-serif;transition:border-color .2s,box-shadow .2s;width:100%}
.form-input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.form-input option{background:var(--bg-card)}
.form-hint{font-size:.68rem;color:var(--t3);margin-top:.1rem}
.pass-wrap{position:relative}
.pass-wrap .form-input{padding-right:2.5rem}
.pass-toggle{position:absolute;right:.7rem;top:50%;transform:translateY(-50%);background:none;border:none;color:var(--t3);cursor:pointer;font-size:.82rem;transition:color .2s}
.pass-toggle:hover{color:var(--t1)}

/* ── Confirm modal ── */
.confirm-icon{width:52px;height:52px;border-radius:50%;background:var(--red-d);color:var(--red);font-size:1.3rem;display:flex;align-items:center;justify-content:center;margin:0 auto .85rem}
.confirm-title{font-size:1rem;font-weight:800;color:var(--t1);text-align:center;margin-bottom:.4rem}
.confirm-sub{font-size:.83rem;color:var(--t2);text-align:center;margin-bottom:1.35rem;line-height:1.5}
.btn-cancel{background:none;border:1px solid var(--bdr);color:var(--t2);border-radius:var(--r-sm);padding:.46rem .95rem;font-size:.78rem;font-weight:600;cursor:pointer;transition:all .2s var(--ease);font-family:'Sora',sans-serif}
.btn-cancel:hover{border-color:var(--bdr-md);color:var(--t1)}
.btn-danger{background:var(--red);color:#fff;border:none;border-radius:var(--r-sm);padding:.46rem .95rem;font-size:.78rem;font-weight:700;cursor:pointer;transition:all .2s var(--ease);font-family:'Sora',sans-serif;box-shadow:0 4px 12px rgba(239,68,68,.35)}
.btn-danger:hover{background:#dc2626;transform:translateY(-1px)}

/* ── Empty state ── */
.empty-state{text-align:center;padding:3.5rem 1rem;color:var(--t3)}
.empty-state i{font-size:2rem;margin-bottom:.75rem;opacity:.3;display:block}
.empty-state p{font-size:.86rem}

/* ── Mobile ── */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s var(--ease),visibility .4s var(--ease)}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:46px;height:46px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)} to{opacity:1;transform:translateY(0)}}
@media(max-width:900px){.sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}.sidebar.mob-open{transform:translateX(0)}.tp-burger{display:flex}.tp-search{max-width:190px}.page{padding:1.1rem .9rem 2rem}}
@media(max-width:640px){.stats-grid{grid-template-columns:1fr 1fr}.tp-search{display:none}.dtbl th:nth-child(4),.dtbl td:nth-child(4),.dtbl th:nth-child(5),.dtbl td:nth-child(5){display:none}.form-grid{grid-template-columns:1fr}.form-group.span2{grid-column:1}}
@media(max-width:380px){.stats-grid{grid-template-columns:1fr}}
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
      <div class="ni"><i class="fas fa-bell"></i></div>
      <span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs>0):?><span class="nb"><?=$nbNotifs?></span><?php endif?>
    </a>
    <a href="rapports.php" class="nav-link" data-tip="Rapports"><div class="ni"><i class="fas fa-file-chart-column"></i></div><span class="nav-lbl">Rapports</span></a>

    <div class="sb-sep">Administration</div>
    <a href="users.php"    class="nav-link adm on" data-tip="Utilisateurs"><div class="ni"><i class="fas fa-users-cog"></i></div><span class="nav-lbl">Utilisateurs</span></a>
    <a href="settings.php" class="nav-link adm"    data-tip="Paramètres"><div class="ni"><i class="fas fa-sliders"></i></div><span class="nav-lbl">Paramètres</span></a>
  </div>

  <div class="sb-foot">
    <div class="sb-av"><?=h($userInit)?></div>
    <div class="sb-pi">
      <div class="sb-pn"><?=h($userName)?></div>
      <div class="sb-pr">Administrateur</div>
    </div>
  </div>
</aside>

<!-- ══════════════════════ MAIN ══════════════════════ -->
<div class="main">

  <!-- TOPBAR -->
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()"><i class="fas fa-bars"></i></button>
    <nav class="breadcrumb">
      <a href="index.php">TontineApp</a>
      <span class="sep">/</span>
      <span class="sep">/</span>
      <span class="cur">Utilisateurs</span>
    </nav>
    <div class="tp-search">
      <i class="fas fa-search si"></i>
      <input type="text" id="topSearch" placeholder="Rechercher un utilisateur…">
    </div>
    <div class="tp-right">
      <button class="icon-btn" onclick="location.href='notifications.php'">
        <i class="fas fa-bell"></i>
        <?php if($nbNotifs>0):?><span class="ndot"></span><?php endif?>
      </button>
      <button class="icon-btn" id="themeBtn"><i class="fas fa-moon" id="themeIco"></i></button>
      <div class="lang-wrap">
        <button class="lang-btn" id="langBtn"><span id="cFlag">🇫🇷</span><span id="cCode">FR</span><i class="fas fa-chevron-down" style="font-size:.52rem;opacity:.5"></i></button>
        <div class="lang-dd" id="langDd">
          <div class="lang-opt on" data-l="fr">🇫🇷 Français</div>
          <div class="lang-opt" data-l="en">🇬🇧 English</div>
          <div class="lang-opt" data-l="es">🇪🇸 Español</div>
        </div>
      </div>
      <div class="user-wrap" id="userWrap">
        <div class="user-chip" id="userChip">
          <div class="chip-av"><?=h($userInit)?></div>
          <span class="chip-name"><?=h($userName)?></span>
          <i class="fas fa-chevron-down chip-caret"></i>
        </div>
        <div class="user-dd" id="userDd">
          <div class="udd-head">
            <div class="udd-av-wrap"><div class="udd-av"><?=h($userInit)?></div><div><div class="udd-name"><?=h($userName)?></div><div class="udd-email"><?=h($userEmail)?></div></div></div>
            <span class="udd-role-badge"><i class="fas fa-shield-halved"></i> Administrateur</span>
          </div>
          <div class="udd-menu">
            <a href="profil.php" class="udd-item"><div class="udd-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-user-circle"></i></div><span>Mon profil</span></a>
            <a href="settings.php" class="udd-item"><div class="udd-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-sliders"></i></div><span>Paramètres</span></a>
            <a href="users.php" class="udd-item"><div class="udd-ico" style="background:var(--cyan-d);color:var(--cyan)"><i class="fas fa-users-cog"></i></div><span>Gestion utilisateurs</span></a>
            <div class="udd-sep"></div>
            <a href="logout.php" class="udd-item danger"><div class="udd-ico"><i class="fas fa-right-from-bracket"></i></div><span>Se déconnecter</span></a>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- PAGE -->
  <main class="page">

    <!-- Heading -->
    <div class="pg-head">
      <div>
        <h1><i class="fas fa-users-cog" style="color:var(--purple);font-size:1.3rem"></i> Gestion des utilisateurs</h1>
        <p>Créez, modifiez et contrôlez les accès à l'application</p>
      </div>
      <button class="btn-primary purple" onclick="openModal('modalAdd')">
        <i class="fas fa-plus"></i> Nouvel utilisateur
      </button>
    </div>

    <!-- Flash -->
    <?php if($flash):?>
    <div class="flash <?=h($flash['type'])?>" id="flashMsg">
      <i class="fas fa-<?=$flash['type']==='success'?'check-circle':($flash['type']==='warning'?'triangle-exclamation':'circle-exclamation')?>"></i>
      <?=h($flash['text'])?>
      <button class="flash-close" onclick="this.parentElement.remove()">✕</button>
    </div>
    <?php endif?>

    <!-- Stats -->
    <div class="stats-grid">
      <div class="stat-card" style="--ca:var(--blue)">
        <div class="stat-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-users"></i></div>
        <div><div class="stat-val" data-count="<?=$nbTotal?>">0</div><div class="stat-lbl">Total utilisateurs</div></div>
      </div>
      <div class="stat-card" style="--ca:var(--purple)">
        <div class="stat-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-shield-halved"></i></div>
        <div><div class="stat-val" data-count="<?=$nbAdmin?>">0</div><div class="stat-lbl">Administrateurs</div></div>
      </div>
      <div class="stat-card" style="--ca:var(--green)">
        <div class="stat-ico" style="background:var(--green-d);color:var(--green)"><i class="fas fa-user"></i></div>
        <div><div class="stat-val" data-count="<?=$nbMembre?>">0</div><div class="stat-lbl">Membres</div></div>
      </div>
      <div class="stat-card" style="--ca:var(--red)">
        <div class="stat-ico" style="background:var(--red-d);color:var(--red)"><i class="fas fa-user-slash"></i></div>
        <div><div class="stat-val" data-count="<?=$nbInactif?>">0</div><div class="stat-lbl">Comptes inactifs</div></div>
      </div>
    </div>

    <!-- Filter bar -->
    <div class="filter-bar">
      <div class="f-wrap">
        <i class="fas fa-search f-ico"></i>
        <input type="text" id="searchInput" class="f-input f-search" placeholder="Nom, prénom ou email…" value="<?=h($search)?>">
      </div>
      <select id="roleFilter" class="f-select">
        <option value="">Tous les rôles</option>
        <option value="admin"  <?=$roleF==='admin' ?'selected':''?>>Admin</option>
        <option value="membre" <?=$roleF==='membre'?'selected':''?>>Membre</option>
      </select>
      <select id="statutFilter" class="f-select">
        <option value="">Tous les statuts</option>
        <option value="actif">Actif</option>
        <option value="inactif">Inactif</option>
      </select>
      <button class="btn-primary" onclick="applyFilters()"><i class="fas fa-filter"></i> Filtrer</button>
      <span class="filter-count" id="filterCount"><?=count($userRows)?> résultat(s)</span>
    </div>

    <!-- Table -->
    <div class="table-card">
      <div class="card-header">
        <div class="card-title">
          <div class="cico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-list"></i></div>
          Liste des utilisateurs
        </div>
        <div style="display:flex;gap:.4rem">
          <button class="btn-primary green" onclick="exportCSV()"><i class="fas fa-download"></i> Exporter</button>
        </div>
      </div>

      <div style="overflow-x:auto">
        <table class="dtbl" id="usersTable">
          <thead>
            <tr>
              <th onclick="sortTable(0)">Utilisateur <i class="fas fa-sort sort-ico"></i></th>
              <th onclick="sortTable(1)">Email <i class="fas fa-sort sort-ico"></i></th>
              <th onclick="sortTable(2)">Rôle <i class="fas fa-sort sort-ico"></i></th>
              <th onclick="sortTable(3)">Statut <i class="fas fa-sort sort-ico"></i></th>
              <th onclick="sortTable(4)">Dernière connexion <i class="fas fa-sort sort-ico"></i></th>
              <th onclick="sortTable(5)">Inscription <i class="fas fa-sort sort-ico"></i></th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody id="usersBody">
          <?php foreach($userRows as $i => $u):
            $col   = $avColors[$u['id'] % count($avColors)];
            $init  = strtoupper(mb_substr($u['prenom'],0,1).mb_substr($u['nom'],0,1));
            $delay = $i * 0.045;
          ?>
            <tr style="transition-delay:<?=$delay?>s"
                data-search="<?=strtolower(h($u['prenom']).' '.h($u['nom']).' '.h($u['email']))?>"
                data-role="<?=h($u['role'])?>"
                data-statut="<?=h($u['statut_membre'])?>">

              <!-- Utilisateur -->
              <td>
                <div class="user-cell">
                  <div class="u-av" style="background:<?=$col?>"><?=$init?></div>
                  <div>
                    <div style="font-weight:700;color:var(--t1);font-size:.83rem"><?=h($u['prenom']).' '.h($u['nom'])?></div>
                    <div class="mono" style="margin-top:.1rem"><?=h($u['telephone'] ?? '—')?></div>
                  </div>
                </div>
              </td>

              <!-- Email -->
              <td><span class="mono" style="color:var(--t1)"><?=h($u['email'])?></span></td>

              <!-- Rôle -->
              <td>
                <span class="bdg <?=h($u['role'])?>">
                  <span class="bdg-dot"></span>
                  <?=ucfirst(h($u['role']))?>
                </span>
              </td>

              <!-- Statut -->
              <td>
                <span class="bdg <?=h($u['statut_membre'])?>">
                  <span class="bdg-dot"></span>
                  <?=ucfirst(h($u['statut_membre']))?>
                </span>
              </td>

              <!-- Dernière connexion -->
              <td class="mono">
                <?= $u['last_login'] ? date('d/m/Y H:i', strtotime($u['last_login'])) : '<span style="color:var(--t3)">Jamais</span>' ?>
              </td>

              <!-- Inscription -->
              <td class="mono"><?=date('d/m/Y', strtotime($u['created_at']))?></td>

              <!-- Actions -->
              <td>
                <div class="act-btns">
                  <button class="act-btn e" title="Modifier"
                    onclick='openEditModal(<?=json_encode([
                      "id"=>$u["id"], "email"=>$u["email"], "role"=>$u["role"],
                      "nom"=>$u["nom"], "prenom"=>$u["prenom"]
                    ])?>)'>
                    <i class="fas fa-pen"></i>
                  </button>
                  <button class="act-btn t" title="<?=$u['statut_membre']==='actif'?'Désactiver':'Activer'?>"
                    onclick="toggleStatut(<?=$u['membre_id']?>, '<?=h($u['statut_membre'])?>', '<?=h($u['prenom'].' '.$u['nom'])?>')">
                    <i class="fas fa-<?=$u['statut_membre']==='actif'?'toggle-on':'toggle-off'?>"></i>
                  </button>
                  <?php if($u['id'] != ($_SESSION['user']['id'] ?? 0)):?>
                  <button class="act-btn d" title="Supprimer"
                    onclick="confirmDelete(<?=$u['id']?>, '<?=h($u['prenom'].' '.$u['nom'])?>')">
                    <i class="fas fa-trash"></i>
                  </button>
                  <?php endif?>
                </div>
              </td>
            </tr>
          <?php endforeach?>
          <?php if(empty($userRows)):?>
            <tr><td colspan="7"><div class="empty-state"><i class="fas fa-users-slash"></i><p>Aucun utilisateur trouvé.</p></div></td></tr>
          <?php endif?>
          </tbody>
        </table>
      </div>

      <div class="pg-bar">
        <span id="pgInfo"></span>
        <div class="pg-btns" id="pgBtns"></div>
      </div>
    </div>

  </main>
</div>
</div>

<!-- ════════════ MODAL AJOUTER ════════════ -->
<div class="modal-overlay" id="modalAdd">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i class="fas fa-user-plus" style="color:var(--blue)"></i> Nouvel utilisateur</div>
      <button class="modal-close" onclick="closeModal('modalAdd')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="add">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span2">
            <label class="form-label">Membre * <span style="font-weight:400;text-transform:none;letter-spacing:0;color:var(--t3)">(doit ne pas avoir de compte)</span></label>
            <select name="membre_id" class="form-input" required id="addMembreSelect">
              <option value="">— Choisir un membre —</option>
              <?php foreach($libresRows as $m):?>
              <option value="<?=$m['id']?>"><?=h($m['prenom'].' '.$m['nom'])?></option>
              <?php endforeach?>
            </select>
            <?php if(empty($libresRows)):?>
            <span class="form-hint" style="color:var(--gold)">⚠ Tous les membres actifs ont déjà un compte.</span>
            <?php endif?>
          </div>
          <div class="form-group span2">
            <label class="form-label">Adresse e-mail *</label>
            <input type="email" name="email" class="form-input" placeholder="utilisateur@tontine.cm" required>
          </div>
          <div class="form-group">
            <label class="form-label">Rôle *</label>
            <select name="role" class="form-input" required>
              <option value="membre">Membre</option>
              <option value="admin">Administrateur</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Mot de passe *</label>
            <div class="pass-wrap">
              <input type="password" name="password" id="addPass" class="form-input" placeholder="Min. 8 caractères" required minlength="6">
              <button type="button" class="pass-toggle" onclick="togglePass('addPass','addPassIco')"><i class="fas fa-eye" id="addPassIco"></i></button>
            </div>
            <span class="form-hint">Min. 6 caractères recommandés</span>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeModal('modalAdd')">Annuler</button>
        <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Créer le compte</button>
      </div>
    </form>
  </div>
</div>

<!-- ════════════ MODAL MODIFIER ════════════ -->
<div class="modal-overlay" id="modalEdit">
  <div class="modal">
    <div class="modal-header">
      <div class="modal-title"><i class="fas fa-pen" style="color:var(--blue)"></i> Modifier l'utilisateur</div>
      <button class="modal-close" onclick="closeModal('modalEdit')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="edit">
      <input type="hidden" name="id" id="editId">
      <div class="modal-body">
        <div class="form-grid">
          <div class="form-group span2" style="background:var(--bg-input);border-radius:var(--r-sm);padding:.65rem .85rem;border:1px solid var(--bdr)">
            <div style="font-size:.8rem;font-weight:700;color:var(--t1)" id="editFullname">—</div>
            <div style="font-size:.72rem;color:var(--t3);margin-top:.1rem">Utilisateur sélectionné</div>
          </div>
          <div class="form-group span2">
            <label class="form-label">Adresse e-mail *</label>
            <input type="email" name="email" id="editEmail" class="form-input" required>
          </div>
          <div class="form-group">
            <label class="form-label">Rôle *</label>
            <select name="role" id="editRole" class="form-input" required>
              <option value="membre">Membre</option>
              <option value="admin">Administrateur</option>
            </select>
          </div>
          <div class="form-group">
            <label class="form-label">Nouveau mot de passe</label>
            <div class="pass-wrap">
              <input type="password" name="password" id="editPass" class="form-input" placeholder="Laisser vide = inchangé">
              <button type="button" class="pass-toggle" onclick="togglePass('editPass','editPassIco')"><i class="fas fa-eye" id="editPassIco"></i></button>
            </div>
            <span class="form-hint">Laissez vide pour conserver l'actuel</span>
          </div>
        </div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeModal('modalEdit')">Annuler</button>
        <button type="submit" class="btn-primary"><i class="fas fa-save"></i> Enregistrer</button>
      </div>
    </form>
  </div>
</div>

<!-- ════════════ MODAL CONFIRMER SUPPRESSION ════════════ -->
<div class="modal-overlay" id="modalConfirm">
  <div class="modal" style="max-width:380px">
    <div class="modal-header">
      <div class="modal-title"><i class="fas fa-trash" style="color:var(--red)"></i> Confirmer la suppression</div>
      <button class="modal-close" onclick="closeModal('modalConfirm')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="delete">
      <input type="hidden" name="id" id="deleteId">
      <div class="modal-body" style="padding-top:1.5rem">
        <div class="confirm-icon"><i class="fas fa-trash"></i></div>
        <div class="confirm-title">Supprimer le compte ?</div>
        <div class="confirm-sub" id="confirmName">Cette action est irréversible. Le membre associé ne pourra plus se connecter.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeModal('modalConfirm')">Annuler</button>
        <button type="submit" class="btn-danger"><i class="fas fa-trash"></i> Supprimer</button>
      </div>
    </form>
  </div>
</div>

<!-- ════════════ MODAL TOGGLE STATUT ════════════ -->
<div class="modal-overlay" id="modalToggle">
  <div class="modal" style="max-width:380px">
    <div class="modal-header">
      <div class="modal-title" id="toggleTitle"><i class="fas fa-toggle-on" style="color:var(--green)"></i> Changer le statut</div>
      <button class="modal-close" onclick="closeModal('modalToggle')"><i class="fas fa-times"></i></button>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="toggle_statut">
      <input type="hidden" name="membre_id" id="toggleMembreId">
      <input type="hidden" name="statut" id="toggleStatutActuel">
      <div class="modal-body" style="padding-top:1.5rem">
        <div class="confirm-icon" id="toggleIcon" style="background:var(--green-d);color:var(--green)"><i class="fas fa-toggle-on"></i></div>
        <div class="confirm-title" id="toggleMsg">Désactiver ce compte ?</div>
        <div class="confirm-sub" id="toggleSub">Le membre ne pourra plus se connecter.</div>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn-cancel" onclick="closeModal('modalToggle')">Annuler</button>
        <button type="submit" class="btn-primary" id="toggleBtn"><i class="fas fa-check"></i> Confirmer</button>
      </div>
    </form>
  </div>
</div>

<!-- ═══════════════ SCRIPTS ═══════════════ -->
<script>
/* ── Theme & Sidebar (identiques dashboard) ── */
let theme = localStorage.getItem('tt') || 'dark';
let lang  = localStorage.getItem('tl') || 'fr';

function applyTheme(th) {
  theme = th; localStorage.setItem('tt', th);
  document.documentElement.setAttribute('data-theme', th);
  document.getElementById('themeIco').className = th === 'dark' ? 'fas fa-moon' : 'fas fa-sun';
}

const sb = document.getElementById('sb');
let mini = localStorage.getItem('sb_mini') === '1';
function setSb(m) { mini = m; sb.classList.toggle('mini', m); localStorage.setItem('sb_mini', m ? '1' : '0'); }
setSb(mini);
document.getElementById('sbToggle').addEventListener('click', () => setSb(!mini));
function openSb() { sb.classList.add('mob-open'); document.getElementById('sbo').classList.add('show'); }
function closeSb() { sb.classList.remove('mob-open'); document.getElementById('sbo').classList.remove('show'); }
document.getElementById('themeBtn').addEventListener('click', () => applyTheme(theme === 'dark' ? 'light' : 'dark'));

/* ── Lang dropdown ── */
const lBtn = document.getElementById('langBtn'), lDd = document.getElementById('langDd');
lBtn.addEventListener('click', e => { e.stopPropagation(); lDd.classList.toggle('open'); });
document.querySelectorAll('.lang-opt').forEach(o => o.addEventListener('click', () => {
  lang = o.dataset.l; localStorage.setItem('tl', lang);
  document.getElementById('cFlag').textContent = {fr:'🇫🇷',en:'🇬🇧',es:'🇪🇸'}[lang];
  document.getElementById('cCode').textContent = lang.toUpperCase();
  document.querySelectorAll('.lang-opt').forEach(x => x.classList.toggle('on', x.dataset.l === lang));
  lDd.classList.remove('open');
}));

/* ── User dropdown ── */
const uChip = document.getElementById('userChip'), uDd = document.getElementById('userDd');
uChip.addEventListener('click', e => { e.stopPropagation(); const o = uDd.classList.toggle('open'); uChip.classList.toggle('open', o); });
document.addEventListener('click', () => { lDd.classList.remove('open'); uDd.classList.remove('open'); uChip.classList.remove('open'); });

/* ── Count-up animé ── */
function animateCounters() {
  document.querySelectorAll('[data-count]').forEach(el => {
    const target = parseInt(el.dataset.count, 10);
    if (target === 0) { el.textContent = '0'; return; }
    const dur = 900, t0 = performance.now();
    const tick = now => {
      const p = Math.min((now - t0) / dur, 1);
      const e = 1 - Math.pow(1 - p, 3);
      el.textContent = Math.round(e * target).toLocaleString('fr-FR');
      if (p < 1) requestAnimationFrame(tick);
    };
    requestAnimationFrame(tick);
  });
}

/* ── Reveal rows ── */
function revealRows() {
  document.querySelectorAll('.stat-card').forEach((el, i) => setTimeout(() => el.classList.add('in'), 80 + i * 70));
  document.querySelectorAll('#usersBody tr').forEach((el, i) => setTimeout(() => el.classList.add('in'), 200 + i * 38));
}

/* ── Flash auto-dismiss ── */
const flashEl = document.getElementById('flashMsg');
if (flashEl) setTimeout(() => {
  flashEl.style.transition = 'opacity .4s, transform .4s';
  flashEl.style.opacity = '0'; flashEl.style.transform = 'translateY(-6px)';
  setTimeout(() => flashEl.remove(), 420);
}, 4500);

/* ════ MODALES ════ */
function openModal(id) { document.getElementById(id).classList.add('open'); }
function closeModal(id) { document.getElementById(id).classList.remove('open'); }
document.querySelectorAll('.modal-overlay').forEach(ov => {
  ov.addEventListener('click', e => { if (e.target === ov) ov.classList.remove('open'); });
});
document.addEventListener('keydown', e => { if (e.key === 'Escape') document.querySelectorAll('.modal-overlay.open').forEach(m => m.classList.remove('open')); });

function openEditModal(u) {
  document.getElementById('editId').value       = u.id;
  document.getElementById('editEmail').value    = u.email;
  document.getElementById('editRole').value     = u.role;
  document.getElementById('editFullname').textContent = u.prenom + ' ' + u.nom;
  document.getElementById('editPass').value     = '';
  openModal('modalEdit');
}

function confirmDelete(id, name) {
  document.getElementById('deleteId').value = id;
  document.getElementById('confirmName').textContent = `Supprimer le compte de « ${name} » ? Cette action est irréversible.`;
  openModal('modalConfirm');
}

function toggleStatut(membreId, statut, name) {
  const desact = statut === 'actif';
  document.getElementById('toggleMembreId').value    = membreId;
  document.getElementById('toggleStatutActuel').value = statut;
  document.getElementById('toggleMsg').textContent   = desact ? `Désactiver le compte de ${name} ?` : `Réactiver le compte de ${name} ?`;
  document.getElementById('toggleSub').textContent   = desact ? 'Le membre ne pourra plus se connecter.' : 'Le membre pourra à nouveau se connecter.';
  const ico = document.getElementById('toggleIcon');
  ico.style.background = desact ? 'var(--red-d)' : 'var(--green-d)';
  ico.style.color = desact ? 'var(--red)' : 'var(--green)';
  ico.innerHTML = desact ? '<i class="fas fa-toggle-off"></i>' : '<i class="fas fa-toggle-on"></i>';
  openModal('modalToggle');
}

/* ── Toggle mot de passe ── */
function togglePass(inputId, iconId) {
  const inp = document.getElementById(inputId);
  const ico = document.getElementById(iconId);
  inp.type = inp.type === 'password' ? 'text' : 'password';
  ico.className = inp.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}

/* ════ FILTRE LIVE ════ */
const PP = 10; let pg = 1, sortCol = -1, sortDir = 1;

function getFilteredRows() {
  const q   = document.getElementById('searchInput').value.toLowerCase().trim();
  const r   = document.getElementById('roleFilter').value;
  const s   = document.getElementById('statutFilter').value;
  return [...document.querySelectorAll('#usersBody tr[data-search]')].filter(row =>
    (!q || row.dataset.search.includes(q)) &&
    (!r || row.dataset.role === r) &&
    (!s || row.dataset.statut === s)
  );
}

function applyFilters() { pg = 1; renderTable(); }

function renderTable() {
  const rows = getFilteredRows();
  let sorted = [...rows];

  if (sortCol >= 0) {
    sorted.sort((a, b) => {
      const at = a.cells[sortCol]?.textContent.trim() || '';
      const bt = b.cells[sortCol]?.textContent.trim() || '';
      return sortDir * at.localeCompare(bt, 'fr');
    });
  }

  const tot = sorted.length, pages = Math.max(1, Math.ceil(tot / PP));
  if (pg > pages) pg = 1;
  const from = (pg - 1) * PP, to = from + PP;

  document.querySelectorAll('#usersBody tr[data-search]').forEach(r => r.style.display = 'none');
  sorted.forEach((r, i) => { r.style.display = (i >= from && i < to) ? '' : 'none'; });

  document.getElementById('filterCount').textContent = `${tot} résultat(s)`;
  document.getElementById('pgInfo').textContent = `${tot ? from + 1 : 0}–${Math.min(to, tot)} / ${tot}`;

  const pb = document.getElementById('pgBtns'); pb.innerHTML = '';
  const mk = (txt, p, dis) => {
    const b = document.createElement('button');
    b.className = 'pg-btn' + (p === pg ? ' on' : ''); b.textContent = txt; b.disabled = dis;
    b.onclick = () => { pg = p; renderTable(); }; return b;
  };
  pb.appendChild(mk('‹', pg - 1, pg === 1));
  for (let i = 1; i <= pages; i++) pb.appendChild(mk(i, i, false));
  pb.appendChild(mk('›', pg + 1, pg === pages));
}

/* Recherche live topbar + barre filtre */
['searchInput','topSearch'].forEach(id => {
  const el = document.getElementById(id);
  if (!el) return;
  el.addEventListener('input', function() {
    if (id === 'topSearch') document.getElementById('searchInput').value = this.value;
    else document.getElementById('topSearch').value = this.value;
    pg = 1; renderTable();
  });
});
document.getElementById('roleFilter').addEventListener('change', applyFilters);
document.getElementById('statutFilter').addEventListener('change', applyFilters);

/* ── Tri colonnes ── */
function sortTable(col) {
  if (sortCol === col) sortDir *= -1; else { sortCol = col; sortDir = 1; }
  document.querySelectorAll('.dtbl th').forEach((th, i) => {
    th.classList.toggle('sorted', i === col);
    const ico = th.querySelector('.sort-ico');
    if (ico) ico.className = `fas fa-sort${i === col ? (sortDir === 1 ? '-up' : '-down') : ''} sort-ico`;
  });
  renderTable();
}

/* ── Export CSV ── */
function exportCSV() {
  const rows = getFilteredRows();
  const header = ['Nom','Prénom','Email','Rôle','Statut','Dernière connexion','Inscription'];
  const lines  = [header.join(';')];
  rows.forEach(r => {
    const cells = [...r.cells].map(c => `"${c.textContent.trim().replace(/"/g,'""')}"`);
    lines.push(cells.slice(0, 6).join(';'));
  });
  const blob = new Blob(['\uFEFF' + lines.join('\n')], { type: 'text/csv;charset=utf-8' });
  const a = document.createElement('a'); a.href = URL.createObjectURL(blob);
  a.download = `utilisateurs_${new Date().toISOString().slice(0,10)}.csv`;
  a.click();
}

/* ── Init ── */
window.addEventListener('load', () => {
  applyTheme(theme);
  // Sync lang flag
  const LM = {fr:{f:'🇫🇷',c:'FR'},en:{f:'🇬🇧',c:'EN'},es:{f:'🇪🇸',c:'ES'}};
  const m = LM[lang] || LM.fr;
  document.getElementById('cFlag').textContent = m.f;
  document.getElementById('cCode').textContent = m.c;
  document.querySelectorAll('.lang-opt').forEach(o => o.classList.toggle('on', o.dataset.l === lang));
  document.getElementById('loader').classList.add('out');
  revealRows();
  animateCounters();
  renderTable();
});
</script>
</body>
</html>