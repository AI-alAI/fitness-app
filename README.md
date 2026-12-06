🏋️ Smart Fitness App

Plateforme web de gestion fitness en architecture 3-tiers, avec trois espaces utilisateurs distincts (Utilisateur, Coach, Admin) et un Coach IA basé sur un LLM via OpenRouter.

Projet de Fin d'Année (PFA) — EMSI Fès, cycle ingénieur Informatique et Réseaux.

📑 Sommaire
- [Aperçu de l'application](#aperçu-de-lapplication)
- [Fonctionnalités](#fonctionnalités)
- [Architecture](#architecture)
- [Stack technique](#stack-technique)
- [Prérequis](#prérequis)
- [Installation](#installation)
- [Configuration](#configuration)
- [Utilisation](#utilisation)
- [Sécurité](#sécurité)
- [Feuille de route](#feuille-de-route)
- [Auteur](#auteur)

---

## 📸 Aperçu de l'application

| Dashboard Admin | Dashboard Utilisateur |
|:---:|:---:|
| ![Dashboard Admin](admin_dashboard.png) | ![Dashboard Utilisateur](user_dashboard.png) |

| Dashboard Coach | Coach IA (Chat) |
|:---:|:---:|
| ![Dashboard Coach](coach_dashboard.png) | ![Chat Coach IA](ai_chat.png) |

---

✨ Fonctionnalités

👤 Utilisateur
- Tableau de bord personnel et calendrier d'entraînement (voir capture ci-dessus)
- Suivi des séances, historique et logs de workout
- Définition et suivi d'objectifs
- Consultation des programmes et des exercices
- **Chat avec le Coach IA** (assistant alimenté par un LLM)
- Messagerie et réclamations

🧑‍🏫 Coach
- Tableau de bord coach avec statistiques (voir capture ci-dessus)
- Gestion des programmes et des exercices
- Suivi des utilisateurs assignés et conseils personnalisés
- Gestion des assignations, des messages et des réclamations

🛠️ Admin
- Gestion des utilisateurs et des coachs
- Gestion des programmes, des exercices et des réclamations
- **Dashboard de vue d'ensemble** avec revenus estimés et inscriptions (voir capture ci-dessus)

🧱 Architecture

Architecture 3-tiers : présentation (HTML/CSS/JS), logique métier (PHP), données (MySQL).

```text
fitness-app/
├── admin/          # Espace administrateur
├── coach/          # Espace coach
├── utilisateur/    # Espace utilisateur
├── auth/           # Authentification (login/register par rôle)
├── config/         # Connexion à la base de données
├── include/        # Header, footer, fonctions communes
├── ajax_*.php      # Endpoints AJAX (chat IA, messagerie)
├── vendor/         # Dépendances Composer
├── composer.json
└── README.md