# MEDIA YAB STATISTIQUES — MVP importateur

## Configuration confirmée
- Campagne A : C1_UNA_MED
- Campagne B : C1_PHY_MED
- Exports : quotidiens et cumulatifs
- Identification agent : nom + matricule
- Vue agent : personnelle, avec cumul intercampagnes

## Contenu
- `database/schema.sql` : base MySQL avec snapshots, table de deltas et table de tentatives de connexion.
- `src/Auth.php` : authentification, sessions sécurisées, rate limiting, rôles.
- `src/ExcelImportService.php` : lecture de la feuille `Recap Mois`, lecture des dates, colonnes et agents.
- `src/TempImportStorage.php` : stockage temporaire signé (token HMAC, TTL 1 heure).
- `src/DeltaService.php` : calcul des deltas entre deux snapshots compatibles.
- `public/import.php` : écran d'import et prévisualisation (réservé admin/supervisor).
- `public/login.php` : page de connexion avec rate limiting.
- `public/logout.php` : déconnexion sécurisée.
- `public/setup.php` : création du premier administrateur.
- `public/agent_dashboard.php` : vue agent (lecture seule de ses propres statistiques).
- `public/deltas.php` : calcul des deltas (réservé admin).
- `public/agents.php` : gestion des agents CRUD (réservé admin).
- `public/agent_campaigns.php` : association agents ↔ campagnes (réservé admin).
- `config/database.php` : connexion PDO.

## Installation locale
1. Installer PHP 8.1+ et Composer.
2. Exécuter `composer install`.
3. Importer `database/schema.sql` dans phpMyAdmin.
4. Configurer `DB_DRIVER` (`mysql` ou `pgsql`), DB_HOST, DB_NAME, DB_USER, DB_PASS, APP_SECRET et les variables de sécurité (SESSION_COOKIE_*, LOGIN_*) dans l'environnement PHP (voir `.env.example`). Pour Supabase sur Vercel, utiliser l'adresse et l'utilisateur du transaction pooler affichés dans **Supabase → Connect**, ainsi que le port fourni (souvent `6543`), `DB_PGSQL_EMULATE_PREPARES=1` et `DB_PGSQL_SSLMODE=require`. En production, garder `SESSION_COOKIE_SECURE=1`.
5. Accéder à `public/setup.php` pour créer le **premier compte administrateur** (username, email, mot de passe min 8 caractères). Cette page est bloquée si un utilisateur existe déjà.
6. Se connecter via `public/login.php`.
7. Créer les agents dans `agents` avec un matricule et `normalized_name` correspondant au nom Hermes sans suffixe inutile.
8. Connecter les agents aux comptes dans `users` et affecter les agents aux campagnes dans `agent_campaigns`.

## Tests
Des tests unitaires sont disponibles avec PHPUnit dans le dossier `tests/Unit/` :
- `AuthTest.php` : authentification, rate limiting, verrouillage après échecs, rôles
- `DeltaServiceTest.php` : calcul des deltas entre snapshots
- `ExcelImportServiceColumnMapTest.php` : mappage des colonnes Excel et normalisation

Pour exécuter les tests :
```bash
composer install --dev
vendor/bin/phpunit
```

## Déploiement Supabase + Vercel

Le projet reste une application PHP et se déploie sur Vercel via son runtime Container (bêta), configuré par le `Dockerfile` à la racine.

1. Pour une base neuve, exécuter `supabase/schema.sql` dans le SQL Editor du projet Supabase. Si le schéma principal existe déjà, exécuter `supabase/runtime_tables.sql` pour ajouter le stockage des sessions et des imports temporaires.
2. Dans Vercel, importer le dépôt Git et sélectionner le preset Container si la détection automatique ne le choisit pas.
3. Ajouter dans les variables d'environnement Vercel `DB_DRIVER=pgsql`, `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASS`, `DB_PGSQL_EMULATE_PREPARES=1`, `DB_PGSQL_SSLMODE=require`, `APP_SECRET`, et les variables `SESSION_COOKIE_*` / `LOGIN_*`. Récupérer l'hôte et l'utilisateur du pooler avec **Supabase → Connect**. Ne pas mettre les secrets dans `vercel.json` ou dans Git.
4. Déployer, puis ouvrir `/setup.php` une seule fois pour créer le premier administrateur.

Les sessions PHP et les aperçus d'import sont stockés dans PostgreSQL, pas sur le disque éphémère des instances Vercel. La table `temp_imports` contient brièvement les fichiers Excel importés; ses lignes expirent après une heure.

## Limites connues de cette version
Cette livraison est un socle de développement, pas un logiciel prêt à ouvrir aux agents.
- Les deux fichiers fournis portent le filtre `campagnes %_C1_MED%`. Ils ne correspondent donc pas au filtre attendu `C1_UNA_MED` ou `C1_PHY_MED`. L'importateur bloque ce cas au lieu d'affecter silencieusement les données à la mauvaise campagne.
- Les deux exemples sont des exports mensuels du 02/11/2026 au 24/11/2026, et non des exports quotidiens démontrés.

## Règle de données
`Recap Mois` est le snapshot de référence. Les feuilles S45, S46, etc. sont des sous-périodes du même fichier et ne doivent pas être additionnées avec le récapitulatif mensuel.
Les deltas quotidiens ne peuvent être calculés qu'entre snapshots compatibles : même campagne, même date de début, même agent et périodes successives. Le premier snapshot ne donne pas à lui seul la répartition quotidienne des jours précédents.
