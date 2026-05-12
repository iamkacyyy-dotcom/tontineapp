# 💰 TontineApp — Système de Gestion de Tontine

Une application web complète pour gérer les tontines traditionnelles africaines : membres, cotisations, et tours de paiement.

![PHP](https://img.shields.io/badge/PHP-8.0+-777BB4?style=flat&logo=php&logoColor=white)
![MySQL](https://img.shields.io/badge/MySQL-5.7+-4479A1?style=flat&logo=mysql&logoColor=white)
![Bootstrap](https://img.shields.io/badge/Bootstrap-5.3-7952B3?style=flat&logo=bootstrap&logoColor=white)

---

## 📸 Aperçu

| Tableau de bord | Membres | Cotisations |
|---|---|---|
| Statistiques + graphique | CRUD complet | Enregistrement + filtres |

---

## ✨ Fonctionnalités

- **Tableau de bord** — Statistiques en temps réel, graphique des cotisations, prochains tours
- **Gestion des membres** — Ajout, modification, suppression, recherche
- **Gestion des tontines** — Création de groupes avec montant, fréquence et date de début
- **Cotisations** — Enregistrement des paiements avec statuts (payée / en attente / retard)
- **Tours de paiement** — Planification et suivi de qui reçoit le pot

---

## 🛠️ Technologies utilisées

- **Backend** : PHP 8.0+ (MySQLi, PDO-ready)
- **Base de données** : MySQL 5.7+
- **Frontend** : HTML5, CSS3, JavaScript
- **UI** : Bootstrap 5.3, Font Awesome 6
- **Graphiques** : Chart.js 4

---

## 🚀 Installation

### Prérequis
- PHP 8.0 ou supérieur
- MySQL 5.7 ou supérieur
- Serveur web : Apache/Nginx ou XAMPP/WAMP (pour le développement local)

### Étapes

**1. Cloner le dépôt**
```bash
git clone https://github.com/votre-username/tontineapp.git
cd tontineapp
```

**2. Créer la base de données**

Importez le fichier `schema.sql` dans votre MySQL :
```bash
mysql -u root -p < schema.sql
```
Ou via phpMyAdmin : Importer → Choisir `schema.sql` → Exécuter

**3. Configurer la connexion**

Ouvrez `db.php` et modifiez :
```php
define('DB_HOST', 'localhost');
define('DB_USER', 'root');       // votre utilisateur
define('DB_PASS', '');           // votre mot de passe
define('DB_NAME', 'gestion_tontine');
```

**4. Lancer l'application**

Avec XAMPP : placez le dossier dans `htdocs/` puis ouvrez `http://localhost/tontineapp`

Avec PHP built-in server :
```bash
php -S localhost:8000
```
Puis ouvrez `http://localhost:8000`

---

## 📁 Structure du projet

```
tontineapp/
├── index.php           # Tableau de bord
├── membres.php         # Gestion des membres
├── tontines.php        # Gestion des tontines
├── cotisations.php     # Enregistrement des cotisations
├── tours.php           # Tours de paiement
├── db.php              # Configuration base de données
├── schema.sql          # Script de création de la BDD
├── assets/
│   └── style.css       # Styles personnalisés
└── includes/
    ├── header.php      # En-tête / navigation partagée
    └── footer.php      # Pied de page partagé
```

---

## 👩‍💻 Auteure

Développé dans le cadre d'un projet académique — BTS Génie Logiciel / ENSPD Douala.

---

## 📄 Licence

MIT — libre d'utilisation et de modification.
