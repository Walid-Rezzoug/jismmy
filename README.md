# JISMY v2 — Intelligent Personalized Nutrition Platform

Plateforme Full-Stack complète de nutrition personnalisée, calcul métabolique, génération de programmes alimentaires 7 jours, suivi quotidien, progression multi-semaines, liste de courses automatique et coach IA (Google Gemini).

## Architecture Technique

- **Frontend** : React 18, Vite, JavaScript JSX, Tailwind CSS (palette officielle JISMY), React Router, Axios, Recharts, Lucide React
- **Backend** : PHP 8.2+ natif (architecture procédurale organisée par fonctionnalités, sans MVC), PDO MySQL (requêtes préparées), cURL
- **Base de données** : MySQL / MariaDB (`backend/database/jismy.sql`, 20 tables, InnoDB, `utf8mb4_unicode_ci`)
- **IA & APIs Nutritionnelles** : Google Gemini API (`GEMINI_API_KEY` côté serveur uniquement), USDA FoodData Central API, Open Food Facts API + base interne 52 aliments vérifiés

Communication : `React + Vite → Axios (/api/...) → PHP (backend/index.php → api/* → services/*) → PDO → MySQL`

---

## Installation Locale (Windows + XAMPP)

1. **Base de données MySQL (`phpMyAdmin`)**
   - Lancez **Apache** et **MySQL** dans le panneau de contrôle XAMPP.
   - Ouvrez `http://localhost/phpmyadmin`.
   - Importez `backend/database/jismy.sql` (crée la base `jismy_v2`, les 20 tables, 13 catégories, 52 aliments et le compte admin `admin@jismy.local` / `JismyAdmin@2026!`).

2. **Configuration Backend PHP**
   - Copiez le dossier `backend/` dans `C:\xampp\htdocs\JISMY\backend` (ou configurez un VirtualHost Apache pointant vers `backend/`).
   - Éditez `backend/.env` (ou placez-le hors webroot dans `C:\xampp\private\jismy_v2\.env`) :
     ```env
     DB_HOST=127.0.0.1
     DB_PORT=3306
     DB_NAME=jismy_v2
     DB_USER=root
     DB_PASSWORD=
     FRONTEND_URL=http://localhost:5173
     GEMINI_API_KEY=votre_cle_gemini
     USDA_API_KEY=votre_cle_usda
     ```
   - Vérifiez l'API : `http://localhost/JISMY/backend/api/health`

3. **Frontend React + Vite**
   ```powershell
   cd frontend
   npm install
   npm run dev
   ```
   Ouvrez `http://localhost:5173`.

## Tests & Validation

```powershell
# Vérification syntaxique PHP + suite de tests
php backend/tests/runTests.php

# Build production React (Vercel / Netlify)
cd frontend
npm run build
```

## Déploiement sur Vercel (Frontend) + Serveur PHP/MySQL (Backend)

1. **Déployer le backend PHP + MySQL** sur un hébergement compatible PHP 8.2+ / MySQL (ex. `https://api.votre-domaine.com`), importer `backend/database/jismy.sql` et renseigner `FRONTEND_URL=https://votre-app.vercel.app` dans `backend/.env` (les domaines `*.vercel.app` sont autorisés automatiquement dans `backend/config/cors.php`).
2. **Déployer sur Vercel** :
   - Connectez le dépôt sur Vercel (les fichiers `vercel.json` et `frontend/vercel.json` gèrent automatiquement le build Vite et le routage SPA).
   - Dans **Settings → Environment Variables**, ajoutez :
     - `VITE_API_URL=https://api.votre-domaine.com/api`
   - *(Alternative same-origin sans cookie tiers)* : ajoutez dans `vercel.json` avant le fallback SPA :
     ```json
     { "source": "/api/:path*", "destination": "https://api.votre-domaine.com/api/:path*" }
     ```
     et gardez `VITE_API_URL=/api`.
