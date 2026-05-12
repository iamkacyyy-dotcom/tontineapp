<?php
// ═══════════════════════════════════════════════════════════
//  notifications.php  —  Centre de notifications (admin)
// ═══════════════════════════════════════════════════════════
session_start();

if (empty($_SESSION['user'])) {
    header('Location: login.php?reason=session_expired');
    exit;
}

if (!isset($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}
$csrfToken = $_SESSION['csrf_token'];

// ── Déconnexion ────────────────────────────────────────────
if (
    isset($_GET['logout']) && $_GET['logout'] === '1' &&
    isset($_GET['token']) &&
    hash_equals($_SESSION['csrf_token'], $_GET['token'])
) {
    $loggedOutName = $_SESSION['user']['prenom'] ?? '';
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
    header('Location: login.php?msg=logged_out&user=' . urlencode($loggedOutName));
    exit;
}

require_once 'db.php';
$db = getDB();

function h(string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); }
function fmt($n): string      { return number_format((float)$n, 0, ',', ' ') . ' F'; }

// ── Actions POST ───────────────────────────────────────────
$flash = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['act'] ?? '';

    // Marquer une notification comme lue
    if ($act === 'mark_read' && !empty($_POST['notif_id'])) {
        $nid = (int)$_POST['notif_id'];
        $db->query("UPDATE notifications SET lu=1 WHERE id=$nid");
    }

    // Marquer toutes comme lues
    if ($act === 'mark_all') {
        $db->query("UPDATE notifications SET lu=1 WHERE lu=0");
        $flash = ['type'=>'success','text'=>'Toutes les notifications ont été marquées comme lues.'];
    }

    // Supprimer une notification
    if ($act === 'delete' && !empty($_POST['notif_id'])) {
        $nid = (int)$_POST['notif_id'];
        $db->query("DELETE FROM notifications WHERE id=$nid");
    }

    // Supprimer toutes les lues
    if ($act === 'delete_read') {
        $db->query("DELETE FROM notifications WHERE lu=1");
        $flash = ['type'=>'success','text'=>'Notifications lues supprimées.'];
    }

    header('Location: notifications.php' . ($flash ? '' : ''));
    // On continue pour afficher le flash
}

// ── GET : mark_read rapide ─────────────────────────────────
if (isset($_GET['mark_all'])) {
    $db->query("UPDATE notifications SET lu=1 WHERE lu=0");
    header('Location: notifications.php');
    exit;
}

// ── Filtre actif ───────────────────────────────────────────
$filtre = $_GET['f'] ?? 'all';
$allowed = ['all','unread','success','info','warning','danger'];
if (!in_array($filtre, $allowed)) $filtre = 'all';

// ── Requête notifications ──────────────────────────────────
$whereClause = '1=1';
if ($filtre === 'unread') $whereClause = 'lu=0';
elseif (in_array($filtre, ['success','info','warning','danger'])) {
    $f = $db->real_escape_string($filtre);
    $whereClause = "type='$f'";
}

// Pagination
$perPage = 20;
$page    = max(1, (int)($_GET['p'] ?? 1));
$offset  = ($page - 1) * $perPage;

$total = (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE $whereClause")->fetch_assoc()['n'];
$pages = max(1, ceil($total / $perPage));
if ($page > $pages) $page = $pages;
$offset = ($page - 1) * $perPage;

$notifRes = $db->query("
    SELECT n.*, m.prenom, m.nom
    FROM notifications n
    LEFT JOIN membres m ON n.membre_id = m.id
    WHERE $whereClause
    ORDER BY n.lu ASC, n.created_at DESC
    LIMIT $perPage OFFSET $offset
");
$notifs = [];
while ($r = $notifRes->fetch_assoc()) $notifs[] = $r;

// ── Compteurs par type ─────────────────────────────────────
$counts = [
    'all'     => (int)$db->query("SELECT COUNT(*) as n FROM notifications")->fetch_assoc()['n'],
    'unread'  => (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE lu=0")->fetch_assoc()['n'],
    'success' => (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE type='success'")->fetch_assoc()['n'],
    'info'    => (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE type='info'")->fetch_assoc()['n'],
    'warning' => (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE type='warning'")->fetch_assoc()['n'],
    'danger'  => (int)$db->query("SELECT COUNT(*) as n FROM notifications WHERE type='danger'")->fetch_assoc()['n'],
];

// ── Session ────────────────────────────────────────────────
$isAdmin   = $_SESSION['user']['role'] === 'admin';
$userName  = $_SESSION['user']['prenom'] ?? 'Admin';
$userNom   = $_SESSION['user']['nom']    ?? '';
$userEmail = $_SESSION['user']['email']  ?? '';
$userRole  = $isAdmin ? 'Administrateur' : 'Membre';
$userInit  = strtoupper(substr($userName,0,1).substr($userNom,0,1));
$lastLogin = isset($_SESSION['user']['last_login'])
             ? date('d/m/Y à H:i', strtotime($_SESSION['user']['last_login']))
             : date('d/m/Y à H:i');

$nbNotifs  = $counts['unread'];
$logoutUrl = '?logout=1&token=' . urlencode($csrfToken);
?>
<!DOCTYPE html>
<html lang="fr" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1.0">
<title>TontineApp — Notifications</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<link href="https://fonts.googleapis.com/css2?family=Sora:wght@300;400;500;600;700;800&family=JetBrains+Mono:wght@400;600&display=swap" rel="stylesheet">
<style>
/* ════ TOKENS ════ */
:root{
  --sb-w:258px; --sb-mini:66px; --top-h:62px;
  --bg:#080c14; --bg-sb:#0c1220; --bg-sb-sec:rgba(255,255,255,.032);
  --bg-card:#101828; --bg-input:#141f31; --bg-hover:rgba(255,255,255,.042);
  --bdr:rgba(255,255,255,.072); --bdr-md:rgba(255,255,255,.13);
  --sb-text:#8b9cb5; --sb-text-on:#f1f5f9; --sb-sep:#2e3e54;
  --gold:#f0b429;   --gold-d:rgba(240,180,41,.14);
  --blue:#3b82f6;   --blue-d:rgba(59,130,246,.14);
  --green:#10b981;  --green-d:rgba(16,185,129,.14);
  --red:#ef4444;    --red-d:rgba(239,68,68,.14);
  --orange:#f97316; --orange-d:rgba(249,115,22,.14);
  --purple:#a78bfa; --purple-d:rgba(167,139,250,.14);
  --cyan:#22d3ee;   --cyan-d:rgba(34,211,238,.14);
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
}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
html,body{height:100%;font-family:'Sora',sans-serif}
body{background:var(--bg);color:var(--t1);overflow:hidden;transition:background var(--dur) var(--ease)}
a{text-decoration:none;color:inherit}
button{font-family:'Sora',sans-serif}
::-webkit-scrollbar{width:4px}
::-webkit-scrollbar-thumb{background:var(--t3);border-radius:2px}

/* ════ SHELL + SIDEBAR ════ */
.shell{display:flex;height:100vh;overflow:hidden}
.sidebar{
  width:var(--sb-w);min-width:var(--sb-w);background:var(--bg-sb);
  border-right:1px solid var(--bdr);display:flex;flex-direction:column;
  height:100vh;position:relative;z-index:200;overflow:hidden;
  transition:width var(--dur) var(--ease),min-width var(--dur) var(--ease),transform var(--dur) var(--ease),background var(--dur) var(--ease);
}
.sidebar.mini{width:var(--sb-mini);min-width:var(--sb-mini)}
.sb-brand{height:var(--top-h);display:flex;align-items:center;gap:.85rem;padding:0 1.15rem;border-bottom:1px solid var(--bdr);flex-shrink:0;overflow:hidden}
.sb-logo{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--gold),#f97316);display:flex;align-items:center;justify-content:center;font-size:1.1rem;box-shadow:0 4px 16px rgba(240,180,41,.28)}
.sb-name{overflow:hidden;transition:opacity var(--dur),width var(--dur)}
.sb-name strong{display:block;font-size:.95rem;font-weight:800;letter-spacing:-.03em;color:var(--sb-text-on);white-space:nowrap}
.sb-name span{display:block;font-size:.64rem;color:var(--gold);font-weight:700;letter-spacing:.1em;text-transform:uppercase;white-space:nowrap}
.sidebar.mini .sb-name{opacity:0;width:0}
.sb-toggle{position:absolute;top:calc(var(--top-h)/2);right:-13px;transform:translateY(-50%);width:26px;height:26px;border-radius:50%;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t2);cursor:pointer;font-size:.62rem;display:flex;align-items:center;justify-content:center;transition:all var(--dur);z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.25)}
.sb-toggle:hover{background:var(--blue);color:#fff;border-color:var(--blue)}
.sidebar.mini .sb-toggle i{transform:rotate(180deg)}
.sb-body{flex:1;overflow-y:auto;overflow-x:hidden;padding:.75rem 0}
.sb-sep{font-size:.6rem;font-weight:700;letter-spacing:.1em;text-transform:uppercase;color:var(--sb-sep);padding:.55rem 1.2rem .25rem;white-space:nowrap;transition:opacity var(--dur)}
.sidebar.mini .sb-sep{opacity:0}
.nav-link{display:flex;align-items:center;gap:.8rem;padding:.58rem 1rem;margin:.06rem .5rem;border-radius:var(--r-sm);color:var(--sb-text);font-size:.82rem;font-weight:500;white-space:nowrap;overflow:hidden;position:relative;transition:background var(--dur),color var(--dur)}
.nav-link:hover{background:var(--bg-hover);color:var(--sb-text-on)}
.nav-link.on{background:var(--blue-d);color:var(--blue);font-weight:700}
.nav-link.on::before{content:'';position:absolute;left:0;top:22%;bottom:22%;width:3px;background:var(--blue);border-radius:0 3px 3px 0}
.nav-link.adm.on{background:var(--purple-d);color:var(--purple)}
.nav-link.adm.on::before{background:var(--purple)}
.nav-link.logout-sb{color:var(--red)}
.nav-link.logout-sb:hover{background:var(--red-d);color:var(--red)}
.nav-link .ni{width:32px;height:32px;border-radius:8px;flex-shrink:0;display:flex;align-items:center;justify-content:center;font-size:.88rem;transition:background var(--dur)}
.nav-link:hover .ni,.nav-link.on .ni{background:var(--bg-sb-sec)}
.nav-lbl{flex:1;transition:opacity var(--dur),width var(--dur)}
.sidebar.mini .nav-lbl{opacity:0;width:0}
.sidebar.mini .nav-link{justify-content:center;padding:.58rem;margin:.06rem .68rem}
.nb{background:var(--red);color:#fff;border-radius:999px;font-size:.6rem;font-weight:700;padding:.08rem .38rem;flex-shrink:0}
.sidebar.mini .nb{display:none}
.sidebar.mini .nav-link::after{content:attr(data-tip);position:absolute;left:calc(100% + 10px);top:50%;transform:translateY(-50%);background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);font-size:.74rem;font-weight:600;padding:.3rem .7rem;border-radius:7px;white-space:nowrap;pointer-events:none;opacity:0;transition:opacity .15s;z-index:999;box-shadow:0 6px 22px rgba(0,0,0,.3)}
.sidebar.mini .nav-link:hover::after{opacity:1}
.sb-foot{border-top:1px solid var(--bdr);padding:.8rem 1rem;display:flex;align-items:center;gap:.7rem;flex-shrink:0;overflow:hidden}
.sb-av{width:36px;height:36px;border-radius:10px;flex-shrink:0;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.82rem;font-weight:700;color:#fff}
.sb-pi{overflow:hidden;flex:1;transition:opacity var(--dur),width var(--dur)}
.sb-pn{font-size:.81rem;font-weight:700;color:var(--sb-text-on);white-space:nowrap}
.sb-pr{font-size:.67rem;color:var(--sb-text);white-space:nowrap}
.sidebar.mini .sb-pi{opacity:0;width:0}
.sidebar.mini .sb-foot{justify-content:center}

/* ════ MAIN + TOPBAR ════ */
.main{flex:1;display:flex;flex-direction:column;overflow:hidden;min-width:0}
.topbar{height:var(--top-h);min-height:var(--top-h);background:rgba(8,12,20,.88);border-bottom:1px solid var(--bdr);backdrop-filter:blur(14px);display:flex;align-items:center;gap:.7rem;padding:0 1.5rem;z-index:100;flex-shrink:0;transition:background var(--dur)}
[data-theme="light"] .topbar{background:rgba(238,242,248,.9)}
.tp-burger{display:none;width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.95rem;align-items:center;justify-content:center}
.breadcrumb{display:flex;align-items:center;gap:.4rem;font-size:.78rem;color:var(--t2)}
.breadcrumb .cur{color:var(--t1);font-weight:700}
.breadcrumb .sep{color:var(--t3)}
.tp-right{display:flex;align-items:center;gap:.45rem;margin-left:auto}
.icon-btn{width:36px;height:36px;border-radius:var(--r-sm);background:none;border:1px solid var(--bdr);color:var(--t2);cursor:pointer;font-size:.88rem;display:flex;align-items:center;justify-content:center;position:relative;transition:all var(--dur)}
.icon-btn:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.user-wrap{position:relative}
.user-chip{display:flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.25rem .7rem .25rem .25rem;cursor:pointer;user-select:none;transition:border-color var(--dur)}
.user-chip:hover{border-color:var(--bdr-md)}
.user-chip.open{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.chip-av{width:27px;height:27px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.68rem;font-weight:700;color:#fff;flex-shrink:0}
.chip-name{font-size:.76rem;font-weight:700;color:var(--t1)}
.chip-caret{font-size:.52rem;color:var(--t3);margin-left:.1rem;transition:transform var(--dur)}
.user-chip.open .chip-caret{transform:rotate(180deg)}
.user-dd{position:absolute;top:calc(100% + .5rem);right:0;width:245px;background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:var(--r);overflow:hidden;box-shadow:0 20px 55px rgba(0,0,0,.4);opacity:0;visibility:hidden;transform:translateY(-6px) scale(.98);transform-origin:top right;transition:all .22s;z-index:1000}
.user-dd.open{opacity:1;visibility:visible;transform:translateY(0) scale(1)}
.udd-head{padding:.85rem 1rem;background:linear-gradient(135deg,rgba(59,130,246,.08),rgba(167,139,250,.06));border-bottom:1px solid var(--bdr)}
.udd-av-wrap{display:flex;align-items:center;gap:.65rem;margin-bottom:.55rem}
.udd-av{width:40px;height:40px;border-radius:10px;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.88rem;font-weight:700;color:#fff;flex-shrink:0}
.udd-name{font-size:.86rem;font-weight:700;color:var(--t1)}
.udd-email{font-size:.68rem;color:var(--t3);overflow:hidden;text-overflow:ellipsis;white-space:nowrap;max-width:155px}
.udd-last{font-size:.67rem;color:var(--t3);margin-top:.4rem;display:flex;align-items:center;gap:.3rem}
.udd-menu{padding:.35rem 0}
.udd-item{display:flex;align-items:center;gap:.65rem;padding:.6rem 1rem;font-size:.8rem;font-weight:500;color:var(--t2);cursor:pointer;transition:background var(--dur),color var(--dur)}
.udd-item:hover{background:var(--bg-hover);color:var(--t1)}
.udd-item .udd-ico{width:28px;height:28px;border-radius:7px;display:flex;align-items:center;justify-content:center;font-size:.76rem;flex-shrink:0}
.udd-item.danger{color:var(--red)}
.udd-item.danger:hover{background:var(--red-d)}
.udd-sep{height:1px;background:var(--bdr);margin:.25rem 0}

/* ════ MODAL DÉCONNEXION ════ */
.modal-bg{position:fixed;inset:0;z-index:5000;background:rgba(0,0,0,.65);backdrop-filter:blur(6px);display:flex;align-items:center;justify-content:center;opacity:0;visibility:hidden;transition:all .22s}
.modal-bg.show{opacity:1;visibility:visible}
.modal{background:var(--bg-card);border:1px solid var(--bdr-md);border-radius:18px;padding:2rem 2rem 1.6rem;width:360px;max-width:92vw;box-shadow:0 32px 80px rgba(0,0,0,.5);transform:scale(.92) translateY(10px);transition:transform .25s;text-align:center}
.modal-bg.show .modal{transform:scale(1) translateY(0)}
.modal-ico{width:62px;height:62px;border-radius:18px;margin:0 auto 1.1rem;background:var(--red-d);border:1px solid rgba(239,68,68,.22);display:flex;align-items:center;justify-content:center;font-size:1.5rem;color:var(--red)}
.modal h3{font-size:1.1rem;font-weight:800;color:var(--t1);margin-bottom:.45rem}
.modal p{font-size:.83rem;color:var(--t2);line-height:1.6;margin-bottom:1.4rem}
.modal-user{display:inline-flex;align-items:center;gap:.5rem;background:var(--bg-input);border:1px solid var(--bdr);border-radius:999px;padding:.3rem .8rem .3rem .4rem;font-size:.79rem;font-weight:700;color:var(--t1);margin-bottom:1.2rem}
.modal-user-av{width:24px;height:24px;border-radius:50%;background:linear-gradient(135deg,var(--blue),var(--purple));display:flex;align-items:center;justify-content:center;font-size:.6rem;font-weight:700;color:#fff}
.modal-btns{display:flex;gap:.7rem}
.btn-cancel{flex:1;padding:.65rem;border-radius:var(--r-sm);background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);font-size:.84rem;font-weight:700;cursor:pointer;transition:all .2s}
.btn-cancel:hover{background:var(--bg-hover);color:var(--t1)}
.btn-logout-modal{flex:1;padding:.65rem;border-radius:var(--r-sm);background:linear-gradient(135deg,#ef4444,#b91c1c);border:none;color:#fff;font-size:.84rem;font-weight:700;cursor:pointer;transition:all .2s;display:flex;align-items:center;justify-content:center;gap:.4rem;text-decoration:none;box-shadow:0 4px 18px rgba(239,68,68,.3)}
.btn-logout-modal:hover{transform:translateY(-1px);box-shadow:0 6px 22px rgba(239,68,68,.4)}
.spin-ico{display:none;width:14px;height:14px;border:2px solid rgba(255,255,255,.3);border-top-color:#fff;border-radius:50%;animation:spin .6s linear infinite}
.btn-logout-modal.loading .btn-txt{display:none}
.btn-logout-modal.loading .spin-ico{display:block}

/* ════ PAGE ════ */
.page{flex:1;overflow-y:auto;padding:1.6rem 1.6rem 3rem;scroll-behavior:smooth}
.page::-webkit-scrollbar{width:4px}
.pg-head{margin-bottom:1.5rem;animation:fsd .5s var(--ease) both;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.75rem}
.pg-head-left h1{font-size:clamp(1.3rem,2.4vw,1.65rem);font-weight:800;letter-spacing:-.04em;display:flex;align-items:center;gap:.6rem}
.pg-head-left p{font-size:.82rem;color:var(--t2);margin-top:.28rem}
.pg-icon{width:42px;height:42px;border-radius:11px;background:var(--gold-d);color:var(--gold);display:flex;align-items:center;justify-content:center;font-size:1rem}
.pg-actions{display:flex;gap:.5rem;flex-wrap:wrap}

/* ════ STATS NOTIF ════ */
.notif-stats{display:grid;grid-template-columns:repeat(auto-fit,minmax(140px,1fr));gap:.85rem;margin-bottom:1.35rem}
.ns-tile{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);padding:.9rem 1rem;cursor:pointer;transition:all .25s var(--ease);position:relative;overflow:hidden;text-decoration:none;display:block}
.ns-tile:hover{border-color:var(--bdr-md);transform:translateY(-2px);box-shadow:0 8px 26px rgba(0,0,0,.2)}
.ns-tile.on{border-color:var(--ca,var(--blue));background:linear-gradient(135deg,rgba(var(--cr,59,130,246),.08),transparent)}
.ns-tile::after{content:'';position:absolute;bottom:0;left:0;right:0;height:2.5px;background:var(--ca,var(--blue));transform:scaleX(0);transform-origin:left;transition:transform .35s}
.ns-tile.on::after,.ns-tile:hover::after{transform:scaleX(1)}
.ns-ico{width:34px;height:34px;border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.82rem;margin-bottom:.55rem}
.ns-num{font-family:'JetBrains Mono',monospace;font-size:1.5rem;font-weight:800;line-height:1;color:var(--t1)}
.ns-lbl{font-size:.7rem;color:var(--t2);margin-top:.18rem}

/* ════ FILTRES ════ */
.notif-toolbar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.65rem;margin-bottom:1rem;padding:.8rem 1.2rem;background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);animation:fu .4s var(--ease) both}
.notif-search{position:relative;flex:1;min-width:180px;max-width:300px}
.notif-search input{width:100%;background:var(--bg-input);border:1px solid var(--bdr);color:var(--t1);border-radius:var(--r-sm);padding:.4rem .9rem .4rem 2.2rem;font-size:.79rem;font-family:'Sora',sans-serif;outline:none;transition:border-color .2s,box-shadow .2s}
.notif-search input:focus{border-color:var(--blue);box-shadow:0 0 0 3px rgba(59,130,246,.12)}
.notif-search input::placeholder{color:var(--t3)}
.notif-search .si{position:absolute;left:.75rem;top:50%;transform:translateY(-50%);color:var(--t3);font-size:.72rem;pointer-events:none}
.tool-btns{display:flex;gap:.4rem;flex-wrap:wrap}
.tb{display:inline-flex;align-items:center;gap:.32rem;background:none;border:1px solid var(--bdr);border-radius:var(--r-sm);padding:.35rem .8rem;font-size:.74rem;font-weight:600;color:var(--t2);cursor:pointer;font-family:'Sora',sans-serif;transition:all .2s}
.tb:hover{background:var(--bg-hover);color:var(--t1);border-color:var(--bdr-md)}
.tb.blue{background:var(--blue-d);color:var(--blue);border-color:rgba(59,130,246,.3)}
.tb.blue:hover{background:var(--blue);color:#fff}
.tb.red{background:var(--red-d);color:var(--red);border-color:rgba(239,68,68,.25)}
.tb.red:hover{background:var(--red);color:#fff}

/* ════ LISTE NOTIFICATIONS ════ */
.notif-list-card{background:var(--bg-card);border:1px solid var(--bdr);border-radius:var(--r);overflow:hidden;animation:fu .45s var(--ease) both}
.notif-list-head{padding:.85rem 1.2rem;border-bottom:1px solid var(--bdr);display:flex;align-items:center;justify-content:space-between;gap:.5rem;font-size:.8rem;color:var(--t2)}
.notif-list-head strong{color:var(--t1);font-weight:700}

.notif-item{
  display:flex;align-items:flex-start;gap:.9rem;
  padding:1rem 1.2rem;
  border-bottom:1px solid var(--bdr);
  transition:background .18s;
  opacity:0;transform:translateX(-6px);
  position:relative;
}
.notif-item.in{opacity:1;transform:translateX(0);transition:opacity .3s var(--ease),transform .3s var(--ease),background .18s}
.notif-item:last-child{border-bottom:none}
.notif-item:hover{background:var(--bg-hover)}
.notif-item.unread{background:linear-gradient(90deg,rgba(59,130,246,.04),transparent)}
.notif-item.unread::before{content:'';position:absolute;left:0;top:0;bottom:0;width:3px;background:var(--blue);border-radius:0 2px 2px 0}

.ni-unread-dot{width:7px;height:7px;border-radius:50%;background:var(--blue);flex-shrink:0;margin-top:.55rem}
.ni-unread-dot.read{background:transparent}

.ni-ico{width:40px;height:40px;border-radius:11px;display:flex;align-items:center;justify-content:center;font-size:.92rem;flex-shrink:0}
.ni-ico.success{background:var(--green-d);color:var(--green)}
.ni-ico.info   {background:var(--blue-d);color:var(--blue)}
.ni-ico.warning{background:var(--gold-d);color:var(--gold)}
.ni-ico.danger {background:var(--red-d);color:var(--red)}

.ni-body{flex:1;min-width:0}
.ni-header{display:flex;align-items:center;gap:.55rem;flex-wrap:wrap;margin-bottom:.22rem}
.ni-title{font-size:.84rem;font-weight:700;color:var(--t1)}
.ni-badge{padding:.12rem .48rem;border-radius:999px;font-size:.63rem;font-weight:700}
.ni-badge.success{background:var(--green-d);color:var(--green)}
.ni-badge.info   {background:var(--blue-d);color:var(--blue)}
.ni-badge.warning{background:var(--gold-d);color:var(--gold)}
.ni-badge.danger {background:var(--red-d);color:var(--red)}
.ni-from{font-size:.72rem;color:var(--t3);display:flex;align-items:center;gap:.3rem}
.ni-from .ni-av{width:18px;height:18px;border-radius:50%;background:var(--blue-d);color:var(--blue);display:flex;align-items:center;justify-content:center;font-size:.55rem;font-weight:700;flex-shrink:0}
.ni-msg{font-size:.79rem;color:var(--t2);line-height:1.55;margin-top:.12rem}
.ni-time{font-size:.68rem;color:var(--t3);margin-top:.3rem;display:flex;align-items:center;gap:.28rem}
.ni-time i{font-size:.6rem;opacity:.6}

.ni-actions{display:flex;flex-direction:column;align-items:flex-end;gap:.35rem;flex-shrink:0}
.ni-act-btn{display:inline-flex;align-items:center;justify-content:center;width:28px;height:28px;border-radius:7px;background:none;border:1px solid var(--bdr);color:var(--t3);cursor:pointer;font-size:.72rem;transition:all .18s}
.ni-act-btn:hover.read-btn{background:var(--blue-d);color:var(--blue);border-color:rgba(59,130,246,.3)}
.ni-act-btn:hover.del-btn {background:var(--red-d);color:var(--red);border-color:rgba(239,68,68,.25)}

/* ════ EMPTY ════ */
.empty-state{text-align:center;padding:4rem 1rem;color:var(--t3)}
.empty-state i{font-size:2.5rem;opacity:.25;display:block;margin-bottom:.75rem}
.empty-state p{font-size:.85rem}

/* ════ PAGINATION ════ */
.pag-bar{display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.45rem;padding:.75rem 1.05rem;border-top:1px solid var(--bdr);font-size:.73rem;color:var(--t2)}
.pag-btns{display:flex;gap:.28rem}
.pag-btn{background:var(--bg-input);border:1px solid var(--bdr);color:var(--t2);border-radius:6px;padding:.22rem .58rem;font-size:.71rem;cursor:pointer;font-family:'Sora',sans-serif;transition:all .18s;text-decoration:none;display:inline-flex;align-items:center}
.pag-btn:hover,.pag-btn.on{background:var(--blue);color:#fff;border-color:var(--blue)}
.pag-btn.disabled{opacity:.35;pointer-events:none}

/* ════ TOAST ════ */
#toast-c{position:fixed;bottom:1.5rem;right:1.5rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem}
.toast-msg{display:flex;align-items:center;gap:.75rem;padding:.85rem 1.2rem;background:var(--bg-card);border:1px solid var(--bdr-md);color:var(--t1);border-radius:12px;font-size:.84rem;box-shadow:0 8px 32px rgba(0,0,0,.35);min-width:260px;animation:tin .35s cubic-bezier(.34,1.56,.64,1) both}
.toast-msg.success{border-left:4px solid var(--green)}
.toast-msg.error  {border-left:4px solid var(--red)}
.toast-msg.out{animation:tout .3s ease forwards}

/* ════ OVERLAY MOBILE ════ */
.sb-overlay{display:none;position:fixed;inset:0;z-index:150;background:rgba(0,0,0,.55);backdrop-filter:blur(3px)}
.sb-overlay.show{display:block}

/* ════ LOADER ════ */
#loader{position:fixed;inset:0;z-index:9999;background:var(--bg);display:flex;align-items:center;justify-content:center;transition:opacity .4s,visibility .4s}
#loader.out{opacity:0;visibility:hidden;pointer-events:none}
.lr{width:46px;height:46px;border:3px solid var(--bdr);border-top-color:var(--gold);border-radius:50%;animation:spin .7s linear infinite}

/* ════ KEYFRAMES ════ */
@keyframes fsd{from{opacity:0;transform:translateY(-12px)}to{opacity:1;transform:translateY(0)}}
@keyframes fu {from{opacity:0;transform:translateY(14px)}to{opacity:1;transform:translateY(0)}}
@keyframes spin{to{transform:rotate(360deg)}}
@keyframes tin {from{opacity:0;transform:translateX(28px) scale(.9)}to{opacity:1;transform:none}}
@keyframes tout{to{opacity:0;transform:translateX(28px)}}

/* ════ RESPONSIVE ════ */
@media(max-width:900px){
  .sidebar{position:fixed;left:0;top:0;transform:translateX(-100%)}
  .sidebar.mob-open{transform:translateX(0)}
  .tp-burger{display:flex}
  .page{padding:1.1rem .9rem 2.5rem}
}
@media(max-width:540px){.notif-stats{grid-template-columns:1fr 1fr}}
</style>
</head>
<body>

<!-- ══ MODAL DÉCONNEXION ══════════════════════════════════ -->
<div class="modal-bg" id="logoutModal" role="dialog" aria-modal="true">
  <div class="modal">
    <div class="modal-ico"><i class="fas fa-right-from-bracket"></i></div>
    <h3>Se déconnecter ?</h3>
    <p>Vous allez quitter votre session.</p>
    <div class="modal-user">
      <div class="modal-user-av"><?=h($userInit)?></div>
      <span><?=h($userName.' '.$userNom)?></span>
    </div>
    <div class="modal-btns">
      <button class="btn-cancel" id="cancelLogout"><i class="fas fa-xmark" style="margin-right:.3rem"></i>Annuler</button>
      <a href="<?=h($logoutUrl)?>" class="btn-logout-modal" id="confirmLogout">
        <span class="btn-txt"><i class="fas fa-right-from-bracket"></i> Déconnecter</span>
        <span class="spin-ico"></span>
      </a>
    </div>
  </div>
</div>

<div id="loader"><div class="lr"></div></div>
<div class="sb-overlay" id="sbo" onclick="closeSb()"></div>
<div id="toast-c"></div>
<?php if ($flash): ?>
<div id="php-flash" data-type="<?=$flash['type']?>" data-text="<?=h($flash['text'])?>"></div>
<?php endif; ?>

<div class="shell">

<!-- ══ SIDEBAR ══════════════════════════════════════════════ -->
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
    <a href="notifications.php" class="nav-link on" data-tip="Notifications">
      <div class="ni"><i class="fas fa-bell"></i></div>
      <span class="nav-lbl">Notifications</span>
      <?php if($nbNotifs>0):?><span class="nb"><?=$nbNotifs?></span><?php endif?>
    </a>
    <a href="rapports.php"    class="nav-link" data-tip="Rapports"><div class="ni"><i class="fas fa-file-chart-column"></i></div><span class="nav-lbl">Rapports</span></a>

    <?php if($isAdmin):?>
    <div class="sb-sep">Administration</div>
    <a href="users.php"       class="nav-link adm" data-tip="Utilisateurs"><div class="ni"><i class="fas fa-users-cog"></i></div><span class="nav-lbl">Utilisateurs</span></a>
    <a href="parametres.php"  class="nav-link adm" data-tip="Paramètres"><div class="ni"><i class="fas fa-sliders"></i></div><span class="nav-lbl">Paramètres</span></a>
    <?php endif?>

    <div class="sb-sep">Compte</div>
    <button class="nav-link logout-sb" data-tip="Déconnecter" onclick="openLogoutModal()" style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
      <div class="ni"><i class="fas fa-right-from-bracket"></i></div><span class="nav-lbl">Déconnexion</span>
    </button>
  </div>

  <div class="sb-foot">
    <div class="sb-av"><?=h($userInit)?></div>
    <div class="sb-pi"><div class="sb-pn"><?=h($userName)?></div><div class="sb-pr"><?=$userRole?></div></div>
  </div>
</aside>

<!-- ══ MAIN ════════════════════════════════════════════════ -->
<div class="main">
  <header class="topbar">
    <button class="tp-burger" id="burger" onclick="openSb()"><i class="fas fa-bars"></i></button>
    <nav class="breadcrumb">
      <a href="index.php">TontineApp</a>
      <span class="sep">/</span>
      <span class="cur">Notifications</span>
    </nav>
    <div class="tp-right">
      <button class="icon-btn" id="themeBtn" title="Thème"><i class="fas fa-moon" id="themeIco"></i></button>
      <div class="user-wrap" id="userWrap">
        <div class="user-chip" id="userChip">
          <div class="chip-av"><?=h($userInit)?></div>
          <span class="chip-name"><?=h($userName)?></span>
          <i class="fas fa-chevron-down chip-caret"></i>
        </div>
        <div class="user-dd" id="userDd">
          <div class="udd-head">
            <div class="udd-av-wrap">
              <div class="udd-av"><?=h($userInit)?></div>
              <div><div class="udd-name"><?=h($userName.' '.$userNom)?></div><div class="udd-email"><?=h($userEmail)?></div></div>
            </div>
            <div class="udd-last"><i class="fas fa-clock" style="font-size:.6rem"></i> <?=h($lastLogin)?></div>
          </div>
          <div class="udd-menu">
            <a href="profil.php" class="udd-item"><div class="udd-ico" style="background:var(--blue-d);color:var(--blue)"><i class="fas fa-user-circle"></i></div><span>Mon profil</span></a>
            <a href="parametres.php" class="udd-item"><div class="udd-ico" style="background:var(--purple-d);color:var(--purple)"><i class="fas fa-sliders"></i></div><span>Paramètres</span></a>
            <div class="udd-sep"></div>
            <button class="udd-item danger" onclick="openLogoutModal()" style="width:100%;background:none;border:none;cursor:pointer;text-align:left">
              <div class="udd-ico"><i class="fas fa-right-from-bracket"></i></div><span>Se déconnecter</span>
            </button>
          </div>
        </div>
      </div>
    </div>
  </header>

  <!-- ══ PAGE ════════════════════════════════════════════ -->
  <main class="page">

    <!-- En-tête page -->
    <div class="pg-head">
      <div class="pg-head-left">
        <h1>
          <div class="pg-icon"><i class="fas fa-bell"></i></div>
          Notifications
        </h1>
        <p>Centre de notifications — <?= $total ?> au total, <?= $counts['unread'] ?> non lue<?= $counts['unread'] > 1 ? 's' : '' ?></p>
      </div>
      <div class="pg-actions">
        <?php if ($counts['unread'] > 0): ?>
        <a href="?mark_all=1" class="tb blue">
          <i class="fas fa-check-double"></i> Tout marquer comme lu
        </a>
        <?php endif; ?>
        <form method="POST" style="display:inline" onsubmit="return confirm('Supprimer toutes les notifications lues ?')">
          <input type="hidden" name="act" value="delete_read">
          <button type="submit" class="tb red">
            <i class="fas fa-trash-can"></i> Supprimer les lues
          </button>
        </form>
      </div>
    </div>

    <!-- Stat tiles -->
    <div class="notif-stats">
      <?php
      $tiles = [
        ['f'=>'all',     'label'=>'Toutes',   'icon'=>'fa-bell',             'ca'=>'var(--blue)',   'bg'=>'var(--blue-d)'],
        ['f'=>'unread',  'label'=>'Non lues', 'icon'=>'fa-circle-dot',       'ca'=>'var(--orange)', 'bg'=>'var(--orange-d)'],
        ['f'=>'success', 'label'=>'Succès',   'icon'=>'fa-check-circle',     'ca'=>'var(--green)',  'bg'=>'var(--green-d)'],
        ['f'=>'info',    'label'=>'Infos',    'icon'=>'fa-info-circle',      'ca'=>'var(--blue)',   'bg'=>'var(--blue-d)'],
        ['f'=>'warning', 'label'=>'Alertes',  'icon'=>'fa-exclamation-triangle','ca'=>'var(--gold)','bg'=>'var(--gold-d)'],
        ['f'=>'danger',  'label'=>'Erreurs',  'icon'=>'fa-times-circle',     'ca'=>'var(--red)',    'bg'=>'var(--red-d)'],
      ];
      foreach ($tiles as $tile):
      ?>
      <a href="?f=<?=$tile['f']?>" class="ns-tile <?= $filtre===$tile['f']?'on':''?>"
         style="--ca:<?=$tile['ca']?>">
        <div class="ns-ico" style="background:<?=$tile['bg']?>;color:<?=$tile['ca']?>">
          <i class="fas <?=$tile['icon']?>"></i>
        </div>
        <div class="ns-num"><?=$counts[$tile['f']]?></div>
        <div class="ns-lbl"><?=$tile['label']?></div>
      </a>
      <?php endforeach; ?>
    </div>

    <!-- Toolbar filtre / recherche -->
    <div class="notif-toolbar">
      <div class="notif-search">
        <i class="fas fa-search si"></i>
        <input type="text" id="searchInput" placeholder="Rechercher dans les notifications…">
      </div>
      <div class="tool-btns">
        <span style="font-size:.73rem;color:var(--t3);padding:.35rem .4rem">
          Filtre : <strong style="color:var(--t1)">
          <?php $flabels=['all'=>'Toutes','unread'=>'Non lues','success'=>'Succès','info'=>'Infos','warning'=>'Alertes','danger'=>'Erreurs'];
          echo $flabels[$filtre] ?? $filtre; ?>
          </strong>
        </span>
        <a href="?f=all" class="tb <?= $filtre==='all'?'blue':''?>"><i class="fas fa-filter-circle-xmark"></i> Réinitialiser</a>
      </div>
    </div>

    <!-- Liste notifications -->
    <div class="notif-list-card">
      <div class="notif-list-head">
        <strong><?= $total ?> notification<?= $total>1?'s':''?></strong>
        <span>Page <?=$page?> / <?=$pages?></span>
      </div>

      <?php if (empty($notifs)): ?>
      <div class="empty-state">
        <i class="fas fa-bell-slash"></i>
        <p>Aucune notification<?= $filtre !== 'all' ? ' dans cette catégorie' : '' ?>.</p>
      </div>
      <?php else: ?>

      <?php
      $typeIcons = [
        'success' => 'fa-check-circle',
        'info'    => 'fa-info-circle',
        'warning' => 'fa-exclamation-triangle',
        'danger'  => 'fa-times-circle',
      ];
      foreach ($notifs as $idx => $n):
        $ico  = $typeIcons[$n['type']] ?? 'fa-bell';
        $ini  = $n['prenom'] ? strtoupper(substr($n['prenom'],0,1).substr($n['nom'],0,1)) : 'SY';
        $from = $n['prenom'] ? h($n['prenom'].' '.$n['nom']) : 'Système';
        $unread = !$n['lu'];
        $dateRaw = strtotime($n['created_at']);
        $diffSec = time() - $dateRaw;
        if ($diffSec < 60) $dateStr = 'À l\'instant';
        elseif ($diffSec < 3600) $dateStr = floor($diffSec/60).' min';
        elseif ($diffSec < 86400) $dateStr = floor($diffSec/3600).' h';
        else $dateStr = date('d/m/Y à H:i', $dateRaw);
      ?>
      <div class="notif-item <?= $unread ? 'unread' : '' ?>" id="ni-<?=$n['id']?>"
           style="transition-delay:<?= $idx*.04 ?>s" data-search="<?= strtolower(h($n['titre']).' '.h($n['message'])) ?>">

        <div class="ni-unread-dot <?= $unread ? '' : 'read' ?>"></div>
        <div class="ni-ico <?= h($n['type']) ?>"><i class="fas <?=$ico?>"></i></div>

        <div class="ni-body">
          <div class="ni-header">
            <span class="ni-title"><?= h($n['titre']) ?></span>
            <span class="ni-badge <?= h($n['type']) ?>"><?= ucfirst(h($n['type'])) ?></span>
            <?php if (!$unread): ?>
            <span style="font-size:.62rem;color:var(--t3);display:flex;align-items:center;gap:.2rem">
              <i class="fas fa-check-double" style="color:var(--blue);font-size:.6rem"></i> Lu
            </span>
            <?php endif; ?>
          </div>
          <div class="ni-from">
            <div class="ni-av"><?=$ini?></div>
            <?=$from?>
          </div>
          <div class="ni-msg"><?= h($n['message']) ?></div>
          <div class="ni-time">
            <i class="fas fa-clock"></i>
            <?=$dateStr?> — <?=date('d/m/Y H:i', $dateRaw)?>
          </div>
        </div>

        <div class="ni-actions">
          <?php if ($unread): ?>
          <form method="POST" style="display:inline">
            <input type="hidden" name="act" value="mark_read">
            <input type="hidden" name="notif_id" value="<?=$n['id']?>">
            <button type="submit" class="ni-act-btn read-btn" title="Marquer comme lu">
              <i class="fas fa-check"></i>
            </button>
          </form>
          <?php endif; ?>
          <form method="POST" style="display:inline"
                onsubmit="return confirm('Supprimer cette notification ?')">
            <input type="hidden" name="act" value="delete">
            <input type="hidden" name="notif_id" value="<?=$n['id']?>">
            <button type="submit" class="ni-act-btn del-btn" title="Supprimer">
              <i class="fas fa-trash-can"></i>
            </button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>

      <!-- Pagination -->
      <?php if ($pages > 1): ?>
      <div class="pag-bar">
        <span><?= ($page-1)*$perPage+1 ?>–<?= min($page*$perPage,$total) ?> / <?=$total?></span>
        <div class="pag-btns">
          <a href="?f=<?=$filtre?>&p=<?=$page-1?>" class="pag-btn <?= $page<=1?'disabled':''?>">‹</a>
          <?php for ($pi=1;$pi<=$pages;$pi++): ?>
          <a href="?f=<?=$filtre?>&p=<?=$pi?>" class="pag-btn <?= $pi===$page?'on':''?>"><?=$pi?></a>
          <?php endfor; ?>
          <a href="?f=<?=$filtre?>&p=<?=$page+1?>" class="pag-btn <?= $page>=$pages?'disabled':''?>">›</a>
        </div>
      </div>
      <?php endif; ?>

      <?php endif; // fin empty check ?>
    </div>

  </main>
</div><!-- /.main -->
</div><!-- /.shell -->

<script>
/* ── Thème ── */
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

/* ── Modal déconnexion ── */
const logoutModal = document.getElementById('logoutModal');
function openLogoutModal() {
  document.getElementById('userDd').classList.remove('open');
  document.getElementById('userChip').classList.remove('open');
  logoutModal.classList.add('show');
  document.body.style.overflow = 'hidden';
}
function closeLogoutModal() { logoutModal.classList.remove('show'); document.body.style.overflow = ''; }
document.getElementById('cancelLogout').addEventListener('click', closeLogoutModal);
logoutModal.addEventListener('click', e => { if(e.target===logoutModal) closeLogoutModal(); });
document.addEventListener('keydown', e => { if(e.key==='Escape') closeLogoutModal(); });
document.getElementById('confirmLogout').addEventListener('click', function(){ this.classList.add('loading'); });

/* ── Dropdown user ── */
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

/* ── Recherche live ── */
document.getElementById('searchInput').addEventListener('input', function() {
  const q = this.value.toLowerCase().trim();
  document.querySelectorAll('.notif-item[data-search]').forEach(el => {
    el.style.display = (!q || el.dataset.search.includes(q)) ? '' : 'none';
  });
});

/* ── Reveal items ── */
function reveal() {
  document.querySelectorAll('.notif-item').forEach((el, i) => {
    setTimeout(() => el.classList.add('in'), 60 + i * 45);
  });
  document.querySelectorAll('.ns-tile').forEach((el, i) => {
    el.style.opacity = '0';
    el.style.transform = 'translateY(10px)';
    setTimeout(() => {
      el.style.transition = 'opacity .35s ease, transform .35s ease';
      el.style.opacity = '1';
      el.style.transform = 'translateY(0)';
    }, 40 + i * 55);
  });
}

/* ── Toast ── */
function showToast(text, type = 'success') {
  const tc = document.getElementById('toast-c');
  const t  = document.createElement('div');
  t.className = `toast-msg ${type}`;
  const ico = type === 'success' ? 'fa-check-circle' : 'fa-times-circle';
  const col = type === 'success' ? 'var(--green)' : 'var(--red)';
  t.innerHTML = `<i class="fas ${ico}" style="color:${col};font-size:.92rem;flex-shrink:0"></i><span>${text}</span>`;
  tc.appendChild(t);
  setTimeout(() => { t.classList.add('out'); setTimeout(() => t.remove(), 320); }, 4000);
}

/* Flash PHP */
const flash = document.getElementById('php-flash');
if (flash) {
  showToast(flash.dataset.text, flash.dataset.type === 'success' ? 'success' : 'error');
  flash.remove();
}

/* ── Init ── */
window.addEventListener('load', () => {
  applyTheme(theme);
  document.getElementById('loader').classList.add('out');
  reveal();
});
</script>
</body>
</html>