<?php
// ═══════════════════════════════════════════════════════════
//  login.php  —  Connexion sécurisée avec redirection par rôle
// ═══════════════════════════════════════════════════════════
session_start();
require_once 'db.php';
require_once 'mailer.php';

// ── Déjà connecté ──────────────────────────────────────────
if (!empty($_SESSION['user'])) {
    header('Location: ' . ($_SESSION['user']['role'] === 'admin' ? 'index.php' : 'dashboard_membre.php'));
    exit;
}

$error   = '';
$success = '';

// ── Traitement POST ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email']    ?? '');
    $password = $_POST['password']      ?? '';
    $db       = getDB();

    if (empty($email) || empty($password)) {
        $error = 'Veuillez remplir tous les champs.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Adresse email invalide.';
    } else {
        // Requête sur la table users + jointure membres pour nom/statut
        $stmt = $db->prepare("
            SELECT u.id AS user_id, u.membre_id, u.email, u.password_hash, u.role, u.last_login,
                   m.nom, m.prenom, m.statut
            FROM   users u
            JOIN   membres m ON m.id = u.membre_id
            WHERE  u.email = ?
            LIMIT  1
        ");
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$user) {
            $error = 'Email ou mot de passe incorrect.';
        } elseif (!password_verify($password, $user['password_hash'])) {
            $error = 'Email ou mot de passe incorrect.';
        } elseif ($user['statut'] !== 'actif') {
            $error = 'Votre compte est désactivé. Contactez l\'administrateur.';
        } else {
            // ── Connexion réussie ──
            session_regenerate_id(true);

            $_SESSION['user'] = [
                'id'        => (int)$user['user_id'],
                'membre_id' => (int)$user['membre_id'],
                'nom'       => $user['nom'],
                'prenom'    => $user['prenom'],
                'email'     => $user['email'],
                'role'      => $user['role'],
            ];

            // Mise à jour last_login dans users
            $db->query("UPDATE users SET last_login = NOW() WHERE id = " . (int)$user['user_id']);

            // ── Envoi de l'alerte email (silencieux, n'arrête pas la connexion) ──
            @sendLoginAlert([
                'prenom' => $user['prenom'],
                'nom'    => $user['nom'],
                'email'  => $user['email'],
                'role'   => $user['role'],
            ]);

            // ── Redirection selon le rôle ──
            $redirect = $user['role'] === 'admin' ? 'index.php' : 'dashboard_membre.php';
            header('Location: ' . $redirect);
            exit;
        }
    }
}
// Message de déconnexion
$logoutMsg = null;
if (isset($_GET['msg']) && $_GET['msg'] === 'logged_out') {
    $prenom = htmlspecialchars($_GET['user'] ?? '');
    $logoutMsg = $prenom ? "À bientôt, $prenom ! Vous avez été déconnecté." : "Vous avez été déconnecté.";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Connexion — TontineApp</title>
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.0/css/all.min.css">
<style>
@import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&family=Fraunces:ital,opsz,wght@0,9..144,300;0,9..144,700;1,9..144,400&display=swap');

*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }

:root {
  --ink:          #060a12;
  --panel-dark:   #0c1221;
  --surface:      #f7f8fc;
  --gold:         #f0b429;
  --blue:         #3b82f6;
  --green:        #10b981;
  --danger:       #ef4444;
  --purple:       #a78bfa;
  --text-main:    #0f172a;
  --text-muted:   #64748b;
  --border:       #e4e9f2;
  --radius:       14px;
  --ease:         cubic-bezier(.4,0,.2,1);
  --dur:          .28s;
}

html, body { height: 100%; font-family: 'Outfit', sans-serif; background: var(--panel-dark); overflow: hidden; }

/* ── Layout ─────────────────────────────────────────────── */
.wrap {
  display: grid;
  grid-template-columns: 1.05fr 1fr;
  height: 100vh;
}
@media (max-width: 860px) {
  .wrap { grid-template-columns: 1fr; }
  .brand { display: none; }
}

/* ── Panel marque ──────────────────────────────────────── */
.brand {
  position: relative;
  background: var(--ink);
  overflow: hidden;
  display: flex;
  flex-direction: column;
  justify-content: space-between;
  padding: 2.75rem 3rem;
}
.brand::before {
  content: '';
  position: absolute;
  inset: 0;
  background-image:
    linear-gradient(rgba(240,180,41,.055) 1px, transparent 1px),
    linear-gradient(90deg, rgba(240,180,41,.055) 1px, transparent 1px);
  background-size: 48px 48px;
}
.orb {
  position: absolute;
  border-radius: 50%;
  filter: blur(90px);
  pointer-events: none;
}
.o1 { width: 360px; height: 360px; background: rgba(59,130,246,.17); top: -90px; right: -80px; }
.o2 { width: 280px; height: 280px; background: rgba(240,180,41,.14); bottom: 60px; left: -60px; }
.o3 { width: 200px; height: 200px; background: rgba(16,185,129,.1); top: 52%; left: 42%; }

.brand-top { position: relative; z-index: 1; }
.logo {
  display: inline-flex;
  align-items: center;
  gap: .75rem;
  margin-bottom: 3rem;
}
.logo-ico {
  width: 46px; height: 46px;
  background: linear-gradient(135deg, var(--gold), #f97316);
  border-radius: 12px;
  display: grid; place-items: center;
  font-size: 1.25rem;
  box-shadow: 0 8px 24px rgba(240,180,41,.3);
}
.logo-name {
  font-family: 'Fraunces', serif;
  font-size: 1.2rem;
  font-weight: 700;
  color: #fff;
  letter-spacing: -.02em;
}
.brand-headline {
  font-family: 'Fraunces', serif;
  font-size: clamp(1.9rem, 3.6vw, 2.65rem);
  font-weight: 700;
  color: #fff;
  line-height: 1.14;
  letter-spacing: -.04em;
  margin-bottom: 1rem;
}
.brand-headline em { font-style: italic; color: var(--gold); }
.brand-desc {
  color: rgba(226,232,244,.5);
  font-size: .92rem;
  line-height: 1.72;
  max-width: 310px;
}

/* ── Cartes stat décoratives ─────────────────────────── */
.stat-cards { position: relative; z-index: 1; display: flex; flex-direction: column; gap: .7rem; }
.sc {
  background: rgba(255,255,255,.055);
  border: 1px solid rgba(255,255,255,.09);
  border-radius: 12px;
  padding: 1rem 1.2rem;
  display: flex;
  align-items: center;
  gap: .85rem;
  backdrop-filter: blur(12px);
  animation: floatUp .8s var(--ease) both;
}
.sc:nth-child(2) { animation-delay: .12s; }
.sc:nth-child(3) { animation-delay: .24s; }
.sc-ico {
  width: 36px; height: 36px;
  border-radius: 8px;
  display: grid; place-items: center;
  font-size: .88rem;
  flex-shrink: 0;
}
.sc-ico.g { background: rgba(240,180,41,.2); color: var(--gold); }
.sc-ico.b { background: rgba(59,130,246,.2); color: var(--blue); }
.sc-ico.e { background: rgba(16,185,129,.2); color: var(--green); }
.sc-val { font-weight: 700; color: #fff; font-size: .97rem; }
.sc-lbl { font-size: .74rem; color: rgba(226,232,244,.48); margin-top: .04rem; }

/* ── Panel formulaire ──────────────────────────────────── */
.form-panel {
  background: var(--surface);
  display: flex;
  align-items: center;
  justify-content: center;
  padding: 2rem;
  overflow: hidden auto;
  position: relative;
}
.form-panel::before {
  content: '';
  position: absolute;
  inset: 0;
  background-image:
    radial-gradient(circle at 70% 15%, rgba(59,130,246,.06) 0%, transparent 50%),
    radial-gradient(circle at 20% 85%, rgba(240,180,41,.05) 0%, transparent 40%);
  pointer-events: none;
}
.form-box {
  width: 100%;
  max-width: 390px;
  position: relative;
  z-index: 1;
  animation: slideIn .55s cubic-bezier(.22,1,.36,1) both;
}

/* ── En-tête ─────────────────────────────────────────── */
.greeting { margin-bottom: 1.9rem; }
.greeting h2 {
  font-family: 'Fraunces', serif;
  font-size: 1.85rem;
  font-weight: 700;
  color: var(--text-main);
  letter-spacing: -.04em;
  line-height: 1.1;
}
.greeting p { color: var(--text-muted); font-size: .9rem; margin-top: .38rem; }

/* ── Tabs rôle ───────────────────────────────────────── */
.role-tabs {
  display: grid;
  grid-template-columns: 1fr 1fr;
  background: #edf0f7;
  border-radius: 10px;
  padding: 4px;
  margin-bottom: 1.5rem;
  gap: 3px;
}
.rtab {
  display: flex;
  align-items: center;
  justify-content: center;
  gap: .4rem;
  padding: .58rem;
  border-radius: 7px;
  font-size: .82rem;
  font-weight: 600;
  cursor: pointer;
  border: none;
  background: transparent;
  color: var(--text-muted);
  font-family: 'Outfit', sans-serif;
  transition: all var(--dur) var(--ease);
}
.rtab.on {
  background: #fff;
  color: var(--text-main);
  box-shadow: 0 2px 8px rgba(0,0,0,.09);
}

/* ── Badge rôle ──────────────────────────────────────── */
.role-badge {
  display: inline-flex;
  align-items: center;
  gap: .4rem;
  padding: .28rem .72rem;
  border-radius: 50px;
  font-size: .74rem;
  font-weight: 700;
  margin-bottom: 1.4rem;
  transition: all var(--dur) var(--ease);
}
.role-badge.admin  { background: rgba(240,180,41,.12); color: #92600a; border: 1px solid rgba(240,180,41,.3); }
.role-badge.membre { background: rgba(59,130,246,.1);  color: #1e40af; border: 1px solid rgba(59,130,246,.28); }

/* ── Alerte ──────────────────────────────────────────── */
.alert {
  display: flex;
  align-items: flex-start;
  gap: .6rem;
  background: #fff5f5;
  border: 1px solid #fecaca;
  border-left: 3px solid var(--danger);
  border-radius: 9px;
  padding: .78rem 1rem;
  margin-bottom: 1.2rem;
  font-size: .84rem;
  color: #7f1d1d;
  animation: shakeX .4s ease;
}
.alert i { color: var(--danger); flex-shrink: 0; margin-top: 1px; }

/* ── Champs ──────────────────────────────────────────── */
.fg { margin-bottom: 1.05rem; }
.flabel {
  display: block;
  font-size: .75rem;
  font-weight: 700;
  letter-spacing: .07em;
  text-transform: uppercase;
  color: var(--text-muted);
  margin-bottom: .42rem;
}
.fw { position: relative; }
.fw .fi {
  position: absolute;
  left: 14px; top: 50%;
  transform: translateY(-50%);
  color: var(--text-muted);
  font-size: .88rem;
  pointer-events: none;
  transition: color var(--dur);
}
.fw input {
  width: 100%;
  padding: .74rem 2.65rem .74rem 2.55rem;
  border: 1.5px solid var(--border);
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .92rem;
  color: var(--text-main);
  background: #fff;
  outline: none;
  transition: border-color var(--dur), box-shadow var(--dur);
}
.fw input:focus { border-color: var(--blue); box-shadow: 0 0 0 3px rgba(59,130,246,.12); }
.fw input:focus + .fi, .fw:focus-within .fi { color: var(--blue); }
.pw-toggle {
  position: absolute;
  right: 12px; top: 50%;
  transform: translateY(-50%);
  background: none; border: none;
  color: var(--text-muted);
  cursor: pointer;
  font-size: .86rem;
  padding: 4px;
  transition: color var(--dur);
}
.pw-toggle:hover { color: var(--blue); }

/* ── Mémoriser & lien oublié ─────────────────────────── */
.form-opts {
  display: flex;
  align-items: center;
  justify-content: space-between;
  margin-bottom: 1.3rem;
  font-size: .8rem;
}
.check-wrap { display: flex; align-items: center; gap: .4rem; cursor: pointer; color: var(--text-muted); }
.check-wrap input[type=checkbox] { accent-color: var(--blue); width: 14px; height: 14px; cursor: pointer; }
.forgot-link { color: var(--blue); text-decoration: none; font-weight: 600; }
.forgot-link:hover { text-decoration: underline; }

/* ── Bouton soumettre ────────────────────────────────── */
.btn-submit {
  width: 100%;
  padding: .84rem;
  background: linear-gradient(135deg, var(--ink), #1a2540);
  color: #fff;
  border: none;
  border-radius: 10px;
  font-family: 'Outfit', sans-serif;
  font-size: .95rem;
  font-weight: 700;
  letter-spacing: .02em;
  cursor: pointer;
  position: relative;
  overflow: hidden;
  box-shadow: 0 4px 18px rgba(6,10,18,.22);
  transition: transform var(--dur) var(--ease), box-shadow var(--dur) var(--ease);
}
.btn-submit::after {
  content: '';
  position: absolute; inset: 0;
  background: linear-gradient(135deg, rgba(240,180,41,.18), rgba(59,130,246,.18));
  opacity: 0;
  transition: opacity var(--dur);
}
.btn-submit:hover:not(:disabled) { transform: translateY(-2px); box-shadow: 0 8px 28px rgba(6,10,18,.32); }
.btn-submit:hover:not(:disabled)::after { opacity: 1; }
.btn-submit:disabled { opacity: .65; cursor: not-allowed; }
.spinner {
  display: none;
  width: 17px; height: 17px;
  border: 2px solid rgba(255,255,255,.3);
  border-top-color: #fff;
  border-radius: 50%;
  animation: spin .65s linear infinite;
  vertical-align: middle;
  margin-right: 6px;
}
.btn-submit.loading .spinner { display: inline-block; }
.btn-submit.loading .btxt { opacity: .75; }

/* ── Pied formulaire ─────────────────────────────────── */
.form-foot {
  text-align: center;
  margin-top: 1.45rem;
  font-size: .8rem;
  color: var(--text-muted);
}
.form-foot a { color: var(--blue); text-decoration: none; font-weight: 600; }
.form-foot a:hover { text-decoration: underline; }

/* ── Animations ──────────────────────────────────────── */
@keyframes floatUp  { from { opacity:0; transform:translateY(20px); } to { opacity:1; transform:none; } }
@keyframes slideIn  { from { opacity:0; transform:translateX(22px); } to { opacity:1; transform:none; } }
@keyframes spin     { to { transform:rotate(360deg); } }
@keyframes shakeX {
  0%,100% { transform:translateX(0); }
  20%,60% { transform:translateX(-5px); }
  40%,80% { transform:translateX(5px); }
}
<?php if ($logoutMsg): ?>
<div style="
  display:flex; align-items:center; gap:.75rem;
  background:linear-gradient(135deg,#ecfdf5,#d1fae5);
  border:1px solid #a7f3d0; border-radius:12px;
  padding:.9rem 1.2rem; margin-bottom:1.25rem;
  font-size:.87rem; color:#065f46; font-weight:500;
">
  <i class="fas fa-check-circle" style="color:#10b981;font-size:1.1rem;flex-shrink:0"></i>
  <?= $logoutMsg ?>
</div>
<?php endif; ?>
</style>
</head>
<body>
<div class="wrap">

  <!-- ════ PANEL MARQUE ════ -->
  <div class="brand">
    <div class="orb o1"></div>
    <div class="orb o2"></div>
    <div class="orb o3"></div>

    <div class="brand-top">
      <div class="logo">
        <div class="logo-ico">🪙</div>
        <span class="logo-name">TontineApp</span>
      </div>
      <h1 class="brand-headline">
        Gérez vos<br>tontines avec<br><em>simplicité.</em>
      </h1>
      <p class="brand-desc">
        Plateforme complète de gestion des tontines collaboratives. Cotisations, tours, membres — tout en un seul endroit.
      </p>
    </div>

    <div class="stat-cards">
      <div class="sc">
        <div class="sc-ico g"><i class="fas fa-shield-halved"></i></div>
        <div><div class="sc-val">100 % Sécurisé</div><div class="sc-lbl">Authentification & chiffrement bcrypt</div></div>
      </div>
      <div class="sc">
        <div class="sc-ico b"><i class="fas fa-bell"></i></div>
        <div><div class="sc-val">Notifications email</div><div class="sc-lbl">Alertes de connexion en temps réel</div></div>
      </div>
      <div class="sc">
        <div class="sc-ico e"><i class="fas fa-chart-line"></i></div>
        <div><div class="sc-val">Tableau de bord</div><div class="sc-lbl">Statistiques et rapports détaillés</div></div>
      </div>
    </div>
  </div>

  <!-- ════ PANEL FORMULAIRE ════ -->
  <div class="form-panel">
    <div class="form-box">

      <div class="greeting">
        <h2>Bon retour 👋</h2>
        <p>Connectez-vous à votre espace TontineApp</p>
      </div>

      <!-- Sélecteur rôle (visuel uniquement — le rôle est lu depuis la BDD) -->
      <div class="role-tabs" role="tablist" aria-label="Type de compte">
        <button class="rtab on" id="tabA" type="button" onclick="switchTab('admin')">
          <i class="fas fa-user-shield"></i> Administrateur
        </button>
        <button class="rtab" id="tabM" type="button" onclick="switchTab('membre')">
          <i class="fas fa-user"></i> Membre
        </button>
      </div>

      <!-- Badge rôle dynamique -->
      <div class="role-badge admin" id="roleBadge">
        <i class="fas fa-user-shield" id="badgeIco"></i>
        <span id="badgeTxt">Accès administrateur</span>
      </div>

      <!-- Erreur PHP -->
      <?php if ($error): ?>
      <div class="alert">
        <i class="fas fa-circle-exclamation"></i>
        <span><?= htmlspecialchars($error) ?></span>
      </div>
      <?php endif; ?>

      <!-- Formulaire -->
      <form method="POST" id="loginForm" novalidate>

        <div class="fg">
          <label class="flabel" for="email">Adresse email</label>
          <div class="fw">
            <input type="email" id="email" name="email"
                   placeholder="votre@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                   required autocomplete="email">
            <i class="fas fa-envelope fi"></i>
          </div>
        </div>

        <div class="fg">
          <label class="flabel" for="password">Mot de passe</label>
          <div class="fw">
            <input type="password" id="password" name="password"
                   placeholder="••••••••"
                   required autocomplete="current-password">
            <i class="fas fa-lock fi"></i>
            <button type="button" class="pw-toggle" onclick="togglePw()" title="Afficher / Masquer">
              <i class="fas fa-eye" id="pwIco"></i>
            </button>
          </div>
        </div>

        <div class="form-opts">
          <label class="check-wrap">
            <input type="checkbox" name="remember" id="remember">
            Se souvenir de moi
          </label>
          <a href="reset_password.php" class="forgot-link">Mot de passe oublié ?</a>
        </div>

        <button type="submit" class="btn-submit" id="submitBtn">
          <span class="spinner"></span>
          <span class="btxt"><i class="fas fa-arrow-right-to-bracket"></i> Se connecter</span>
        </button>
      </form>

      <div class="form-foot">
        <br>
        <small style="color:#c0c9d8;font-size:.75rem">
          <i class="fas fa-info-circle"></i>
          Accès admin : <code>justadmin@gmail.com</code> / <code>Admin@2026</code>
        </small>
      </div>

    </div>
  </div>
</div>

<script>
/* ── Switcher visuel (déco seulement) ── */
function switchTab(role) {
  const badge = document.getElementById('roleBadge');
  const ico   = document.getElementById('badgeIco');
  const txt   = document.getElementById('badgeTxt');
  document.getElementById('tabA').classList.toggle('on', role === 'admin');
  document.getElementById('tabM').classList.toggle('on', role === 'membre');
  if (role === 'admin') {
    badge.className = 'role-badge admin';
    ico.className   = 'fas fa-user-shield';
    txt.textContent = 'Accès administrateur';
  } else {
    badge.className = 'role-badge membre';
    ico.className   = 'fas fa-user';
    txt.textContent = 'Espace membre';
  }
}

/* ── Afficher / masquer mdp ── */
function togglePw() {
  const inp = document.getElementById('password');
  const ico = document.getElementById('pwIco');
  inp.type      = inp.type === 'password' ? 'text' : 'password';
  ico.className = inp.type === 'password' ? 'fas fa-eye' : 'fas fa-eye-slash';
}

/* ── Animation bouton submit ── */
document.getElementById('loginForm').addEventListener('submit', function(e) {
  const em = document.getElementById('email').value.trim();
  const pw = document.getElementById('password').value.trim();
  if (!em || !pw) { e.preventDefault(); return; }
  const btn = document.getElementById('submitBtn');
  btn.classList.add('loading');
  btn.querySelector('.btxt').textContent = 'Connexion…';
  btn.disabled = true;
});
</script>
</body>
</html>