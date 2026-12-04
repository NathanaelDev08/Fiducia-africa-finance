# Boucle de test et retours utilisateurs — plan d'implémentation

**Date :** 2026-12-04
**Design approuvé :** `docs/superpowers/specs/2026-12-04-boucle-test-feedback-design.md`
**Objectif :** permettre à trois testeurs de se connecter sur Render, de suivre
cinq scénarios et de laisser un avis ; le propriétaire lit et trie ces avis.
Render reste le seul site actif, Supabase la seule base, Supabase Storage le
seul stockage de fichiers, le VPS OCI est arrêté sans être détruit.

## Résultat attendu

- Un lien « Donner mon avis » dans la navigation de l'ERP.
- Un formulaire avec catégorie, note facultative, message et page concernée.
- Une page `/super-admin/feedback` réservée aux super-admins, avec filtre par
  statut et actions « marquer lu » / « archiver ».
- Trois comptes `test-*` dans une entreprise de démonstration, sans OTP ni
  changement de mot de passe forcé.
- Les avatars et photos employés stockés dans un bucket Supabase privé, servis
  par URL signée, et conservés après un redéploiement Render.
- Render maintenu éveillé par UptimeRobot toutes les 5 minutes, avec un
  workflow GitHub Actions en secours.
- Le VPS OCI arrêté (`docker compose down`), volumes et instance conservés.

## Conventions du dépôt

- PHP 8.5, Laravel 11, Inertia 2, React 18, TypeScript, Tailwind.
- Tests : PHPUnit, `RefreshDatabase`, SQLite en mémoire (`phpunit.xml`).
- Rôles Spatie : `Role::firstOrCreate(['name' => ..., 'guard_name' => 'web'])`.
- Les secrets ne sont **jamais** écrits dans Git. Les variables Render
  sensibles utilisent `sync: false`.
- Les tests Inertia utilisent `assertInertia` (déjà installé via
  `inertiajs/inertia-laravel`).
- Commandes de vérification :
  - `php artisan test --filter=...`
  - `npm run build`
  - `./vendor/bin/pint --dirty`

## Ordre des tâches

1. Table, modèle et soumission d'un avis (backend).
2. Formulaire et lien de navigation (frontend).
3. Page super-admin et changement de statut.
4. Stockage Supabase + test d'upload.
5. Commande de création des comptes testeurs + guide.
6. Workflow GitHub Actions + UptimeRobot.
7. Arrêt du VPS et documentation.
8. Vérification finale, déploiement et preuves.

---

## Tâche 0 — Committer le design et ce plan

```bash
git add docs/superpowers/specs/2026-12-04-boucle-test-feedback-design.md \
        docs/superpowers/plans/2026-12-04-boucle-test-feedback.md
git commit -m "docs(test): design et plan de la boucle de test"
git push origin main
```

Aucun code applicatif n'est encore modifié. Cette tâche rend le plan
disponible pour les agents d'implémentation et pour l'historique.

---

## Tâche 1 — Table `feedback`, modèle et soumission

**Fichiers :**
- `database/migrations/2026_12_04_000001_create_feedback_table.php`
- `app/Models/Feedback.php`
- `app/Http/Controllers/FeedbackController.php`
- `routes/web.php`
- `tests/Feature/FeedbackSubmissionTest.php`

### 1.1 Écrire les tests d'abord

Créer `tests/Feature/FeedbackSubmissionTest.php` avec :

```php
<?php

namespace Tests\Feature;

use App\Models\Company;
use App\Models\Feedback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class FeedbackSubmissionTest extends TestCase
{
    use RefreshDatabase;

    private function makeCompany(string $slug = 'demo'): Company
    {
        return Company::create([
            'name' => 'FIDUCIA Démo',
            'slug' => $slug,
            'short_name' => 'DEMO',
            'currency' => 'XOF',
            'timezone' => 'Africa/Abidjan',
            'is_active' => true,
        ]);
    }

    public function test_guest_cannot_submit_feedback(): void
    {
        $this->post('/feedback', [
            'category' => 'bug',
            'message' => 'Un message suffisamment long.',
        ])->assertRedirect('/login');

        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_authenticated_user_can_submit_feedback(): void
    {
        $company = $this->makeCompany();
        $user = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->post('/feedback', [
            'category' => 'bug',
            'rating' => 4,
            'message' => 'Le bouton de validation ne répond pas.',
            'page_url' => '/comptabilite',
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'company_id' => $company->id,
            'category' => 'bug',
            'rating' => 4,
            'status' => Feedback::STATUS_NEW,
            'page_url' => '/comptabilite',
        ]);
    }

    public function test_author_company_and_status_are_forged_server_side(): void
    {
        $company = $this->makeCompany('demo-2');
        $otherCompany = $this->makeCompany('autre');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $user->companies()->attach($company->id, ['role' => 'employee', 'is_active' => true]);

        $this->actingAs($user)->post('/feedback', [
            'category' => 'suggestion',
            'message' => 'Ajouter un filtre par période.',
            'user_id' => $other->id,
            'company_id' => $otherCompany->id,
            'status' => Feedback::STATUS_ARCHIVED,
        ])->assertRedirect();

        $this->assertDatabaseHas('feedback', [
            'user_id' => $user->id,
            'company_id' => $company->id,
            'status' => Feedback::STATUS_NEW,
        ]);
        $this->assertDatabaseMissing('feedback', ['user_id' => $other->id]);
    }

    public function test_invalid_feedback_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post('/feedback', [
            'category' => 'inconnue',
            'rating' => 9,
            'message' => 'court',
        ])->assertSessionHasErrors(['category', 'rating', 'message']);

        $this->assertDatabaseCount('feedback', 0);
    }

    public function test_feedback_page_is_displayed(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get('/feedback')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Feedback/Index')
                ->has('categories', 3));
    }
}
```

Lancer :

```bash
php artisan test --filter=FeedbackSubmissionTest
```

Attendu : échec (route et table absentes). C'est le test rouge de départ.

### 1.2 Créer la migration

```bash
php artisan make:migration create_feedback_table --create=feedback
```

Contenu exact de `up()` :

```php
Schema::create('feedback', function (Blueprint $table) {
    $table->id();
    $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
    $table->foreignId('company_id')->nullable()->constrained()->nullOnDelete();
    $table->string('category', 20)->default('autre')->index();
    $table->unsignedTinyInteger('rating')->nullable();
    $table->text('message');
    $table->string('page_url', 2048)->nullable();
    $table->string('status', 20)->default('new')->index();
    $table->timestamps();

    $table->index(['status', 'created_at']);
    $table->index(['user_id', 'created_at']);
});
```

`down()` : `Schema::dropIfExists('feedback');`

### 1.3 Créer le modèle

`app/Models/Feedback.php` :

```php
<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Feedback extends Model
{
    public const CATEGORY_BUG = 'bug';
    public const CATEGORY_SUGGESTION = 'suggestion';
    public const CATEGORY_OTHER = 'autre';
    public const CATEGORIES = [self::CATEGORY_BUG, self::CATEGORY_SUGGESTION, self::CATEGORY_OTHER];

    public const STATUS_NEW = 'new';
    public const STATUS_READ = 'read';
    public const STATUS_ARCHIVED = 'archived';
    public const STATUSES = [self::STATUS_NEW, self::STATUS_READ, self::STATUS_ARCHIVED];

    protected $table = 'feedback';

    protected $fillable = [
        'user_id',
        'company_id',
        'category',
        'rating',
        'message',
        'page_url',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'rating' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}
```

### 1.4 Créer le contrôleur

`app/Http/Controllers/FeedbackController.php` :

```php
<?php

namespace App\Http\Controllers;

use App\Models\Feedback;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class FeedbackController extends Controller
{
    public function index(): Response
    {
        return Inertia::render('Feedback/Index', [
            'categories' => Feedback::CATEGORIES,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'category' => ['required', Rule::in(Feedback::CATEGORIES)],
            'rating' => ['nullable', 'integer', 'between:1,5'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
            'page_url' => ['nullable', 'string', 'max:2048'],
        ]);

        $user = $request->user();
        $company = $user->currentCompany() ?? $user->companies()->first();

        Feedback::create([
            ...$validated,
            'user_id' => $user->id,
            'company_id' => $company?->id,
            'status' => Feedback::STATUS_NEW,
        ]);

        return back()->with('success', 'Merci, votre avis a bien été enregistré.');
    }
}
```

### 1.5 Ajouter les routes

Dans `routes/web.php`, à côté du groupe avatar (vers la ligne 295), ajouter :

```php
Route::middleware(['auth'])->group(function () {
    Route::get('/feedback', [\App\Http\Controllers\FeedbackController::class, 'index'])->name('feedback.index');
    Route::post('/feedback', [\App\Http\Controllers\FeedbackController::class, 'store'])->name('feedback.store');
});
```

### 1.6 Vérifier et committer

```bash
php artisan test --filter=FeedbackSubmissionTest
./vendor/bin/pint --dirty
git add database/migrations app/Models/Feedback.php app/Http/Controllers/FeedbackController.php routes/web.php tests/Feature/FeedbackSubmissionTest.php
git commit -m "feat(feedback): table, modèle et soumission d'un avis"
```

Attendu : 5 tests passent.

---

## Tâche 2 — Formulaire « Donner mon avis » et navigation

**Fichiers :**
- `resources/js/Pages/Feedback/Index.tsx`
- `resources/js/Layouts/ErpLayout.tsx`

### 2.1 Créer la page

`resources/js/Pages/Feedback/Index.tsx` doit :

- utiliser `ErpLayout`, `Head`, `useForm`, `useEffect` ;
- proposer un `<select>` catégorie (`bug`, `suggestion`, `autre`) ;
- proposer une note facultative de 1 à 5 (`<select>` avec option vide) ;
- proposer un `<textarea>` message (10 à 2000 caractères) ;
- préremplir `page_url` avec `window.location.pathname` au montage et l'afficher
  en lecture seule ;
- afficher les erreurs de validation ;
- envoyer `post('/feedback', { preserveScroll: true, onSuccess: () => reset('message', 'rating') })` ;
- ne jamais envoyer `user_id`, `company_id` ni `status`.

Libellés attendus : « Catégorie », « Note (facultatif) », « Votre message »,
« Page concernée », bouton « Envoyer mon avis ». Le message d'aide doit
rappeler de décrire l'action faite, le résultat attendu et le résultat obtenu.

### 2.2 Ajouter le lien dans la navigation

Dans `resources/js/Layouts/ErpLayout.tsx` :

1. importer `MessageSquare` depuis `lucide-react` ;
2. ajouter en fin de `menuItems` :

```ts
{ name: 'Donner mon avis', href: route('feedback.index'), icon: MessageSquare },
```

Le même tableau alimente la navigation mobile : aucun autre changement.

### 2.3 Vérifier et committer

```bash
npm run build
git add resources/js/Pages/Feedback/Index.tsx resources/js/Layouts/ErpLayout.tsx
git commit -m "feat(feedback): formulaire et lien de navigation"
```

Attendu : `tsc` et Vite passent sans erreur.

---

## Tâche 3 — Liste super-admin et changement de statut

**Fichiers :**
- `app/Http/Controllers/SuperAdmin/FeedbackController.php`
- `routes/super-admin.php`
- `resources/js/Pages/SuperAdmin/Feedback/Index.tsx`
- `resources/js/Pages/SuperAdmin/Dashboard.tsx`
- `tests/Feature/FeedbackAdminTest.php`

### 3.1 Écrire les tests d'abord

`tests/Feature/FeedbackAdminTest.php` doit couvrir :

```php
protected function setUp(): void
{
    parent::setUp();
    $this->app['cache']->forget('spatie.permission.cache');

    foreach (['super-admin', 'admin-company', 'employee'] as $name) {
        Role::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
    }
}
```

Tests :

1. `test_guest_is_redirected_to_login` : `get('/super-admin/feedback')`
   → redirection `/login`.
2. `test_regular_user_cannot_access_feedback_admin` : utilisateur avec rôle
   `employee` → `assertForbidden()`.
3. `test_super_admin_sees_feedback_list` : créer un `Feedback`, un super-admin
   avec `assignRole('super-admin')`, puis :

```php
$this->actingAs($superAdmin)->get('/super-admin/feedback')
    ->assertOk()
    ->assertInertia(fn (Assert $page) => $page
        ->component('SuperAdmin/Feedback/Index')
        ->has('feedback.data', 1)
        ->where('feedback.data.0.status', Feedback::STATUS_NEW));
```

4. `test_super_admin_can_mark_feedback_as_read` : POST
   `/super-admin/feedback/{id}/status` avec `status=read` → base mise à jour.
5. `test_invalid_status_is_rejected` : `status=supprime` → erreur de session,
   statut inchangé.
6. `test_regular_user_cannot_change_status` : rôle `employee` → 403.

Lancer `php artisan test --filter=FeedbackAdminTest` : échec attendu.

### 3.2 Créer le contrôleur admin

`app/Http/Controllers/SuperAdmin/FeedbackController.php` :

- `index(Request $request)` :
  - lit `status` dans la requête, accepte `all` ou une valeur de
    `Feedback::STATUSES`, sinon `all` ;
  - `Feedback::with(['user:id,name,email', 'company:id,name'])->latest()` ;
  - filtre par statut si différent de `all` ;
  - pagine 50 par page avec `withQueryString()` ;
  - passe `feedback` (paginateur), `status` (filtre actif) et `counts`
    (`all`, `new`, `read`, `archived`) à
    `Inertia::render('SuperAdmin/Feedback/Index', ...)`.
- `updateStatus(Request $request, Feedback $feedback)` :
  - valide `status` avec `Rule::in(Feedback::STATUSES)` ;
  - met à jour ;
  - `return back()->with('success', 'Statut de l’avis mis à jour.');`.

### 3.3 Ajouter les routes

Dans `routes/super-admin.php`, dans le groupe existant :

```php
Route::get('/feedback', [\App\Http\Controllers\SuperAdmin\FeedbackController::class, 'index'])->name('feedback.index');
Route::post('/feedback/{feedback}/status', [\App\Http\Controllers\SuperAdmin\FeedbackController::class, 'updateStatus'])->name('feedback.status');
```

### 3.4 Créer la page admin

`resources/js/Pages/SuperAdmin/Feedback/Index.tsx` doit :

- utiliser `ErpLayout` et `Head` ;
- afficher quatre filtres : Tous, Nouveaux, Lus, Archivés, avec le compteur ;
- afficher chaque avis : catégorie, note, message, auteur (`user?.name` ou
  « Utilisateur supprimé »), entreprise, page concernée, date, statut ;
- proposer « Marquer lu » si `status !== 'read'` et « Archiver » si
  `status !== 'archived'`, via
  `router.post(`/super-admin/feedback/${id}/status`, { status }, { preserveScroll: true })` ;
- afficher la pagination à partir de `feedback.links` ;
- afficher un état vide « Aucun avis pour ce filtre. ».

### 3.5 Ajouter l'accès depuis le tableau de bord

Dans `resources/js/Pages/SuperAdmin/Dashboard.tsx`, ajouter dans l'en-tête :

```tsx
<Link href="/super-admin/feedback" className="rounded bg-emerald-600 px-4 py-2 text-white hover:bg-emerald-700">
    Avis testeurs
</Link>
```

### 3.6 Vérifier et committer

```bash
php artisan test --filter=FeedbackAdminTest
npm run build
./vendor/bin/pint --dirty
git add app/Http/Controllers/SuperAdmin/FeedbackController.php routes/super-admin.php resources/js/Pages/SuperAdmin/Feedback/Index.tsx resources/js/Pages/SuperAdmin/Dashboard.tsx tests/Feature/FeedbackAdminTest.php
git commit -m "feat(feedback): liste super-admin et gestion des statuts"
```

Attendu : 6 tests passent, build TypeScript OK.

---

## Tâche 4 — Stockage Supabase (S3 privé + URL signées)

> **Ordre critique :** ne pas pousser `UPLOADS_DISK=s3` avant que le bucket et
> les clés S3 existent. Un déploiement avec `s3` mais sans clés valides casse
> les uploads. La procédure ci-dessous fait la bascule en deux temps.

**Fichiers :**
- `render.yaml`
- `tests/Feature/AvatarStorageTest.php`
- `docs/guide-technique.md`

### 4.1 Écrire le test de stockage

`tests/Feature/AvatarStorageTest.php` :

```php
<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarStorageTest extends TestCase
{
    use RefreshDatabase;

    public function test_avatar_is_stored_on_the_configured_disk(): void
    {
        Storage::fake('s3');
        config(['filesystems.uploads_disk' => 's3']);

        $user = User::factory()->create();

        $this->actingAs($user)->patch('/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg'),
        ])->assertSessionHasNoErrors();

        $path = $user->fresh()->getRawOriginal('avatar_url');

        $this->assertNotNull($path);
        $this->assertStringStartsWith('avatars/' . $user->id . '/', $path);
        Storage::disk('s3')->assertExists($path);
    }
}
```

Lancer `php artisan test --filter=AvatarStorageTest`. Ce test caractérise le
comportement existant de `Media` : il doit passer avant la configuration, et
rester vert après.

### 4.2 Première passe : ajouter les variables sans activer S3

Dans `render.yaml`, garder `UPLOADS_DISK=public` et ajouter les variables
suivantes :

```yaml
      # Fichiers utilisateurs : Supabase Storage (S3 privé, URL signées).
      # Les clés S3 sont saisies dans le dashboard Render, jamais ici.
      - key: AWS_DEFAULT_REGION
        value: eu-west-1
      - key: AWS_BUCKET
        value: fiducia-media
      - key: AWS_ENDPOINT
        value: https://wifgzyhgtbvnvywdtbck.storage.supabase.co/storage/v1/s3
      - key: AWS_USE_PATH_STYLE_ENDPOINT
        value: "true"
      - key: AWS_ACCESS_KEY_ID
        sync: false
      - key: AWS_SECRET_ACCESS_KEY
        sync: false
```

Committer et pousser **cette première passe** :

```bash
git add render.yaml
git commit -m "chore(storage): préparer les variables Supabase Storage"
git push origin main
```

Attendre que le Blueprint Render soit `in_sync`.

### 4.3 Étapes humaines dans Supabase et Render

À faire par le propriétaire, puis à vérifier :

1. Supabase → Storage → **New bucket** : nom `fiducia-media`, **private**,
   pas d'accès public.
2. Supabase → Storage → Settings → **S3** : activer la connexion, noter la
   région (`eu-west-1`) et l'endpoint, puis générer une paire de clés.
3. Render → service `fiducia-erp` → Environment : saisir
   `AWS_ACCESS_KEY_ID` et `AWS_SECRET_ACCESS_KEY`, enregistrer.
4. Vérifier que le Blueprint reste `in_sync` et que les deux secrets ne sont
   pas affichés en clair dans `render.yaml`.

### 4.4 Deuxième passe : basculer les uploads sur S3

Une fois les clés en place, remplacer dans `render.yaml` :

```yaml
      - key: UPLOADS_DISK
        value: s3
```

Ne pas modifier `FILESYSTEM_DISK` (reste `local`). Ne pas ajouter `AWS_URL` :
les objets sont privés et servis par URL signée. Committer et pousser cette
deuxième passe, puis vérifier que le déploiement Render réussit.

### 4.5 Mettre à jour la documentation technique

Dans `docs/guide-technique.md`, remplacer la phrase « les fichiers déposés dans
`UPLOADS_DISK=public` sont perdus à chaque redéploiement » par la configuration
réelle : Supabase Storage, bucket privé `fiducia-media`, endpoint S3 du projet,
région `eu-west-1`, chemin forcé, URL signées, clés uniquement dans Render.
Ajouter la procédure de rotation des clés S3.

### 4.6 Vérifier et committer

```bash
php artisan test --filter=AvatarStorageTest
git add render.yaml tests/Feature/AvatarStorageTest.php docs/guide-technique.md
git commit -m "feat(storage): stocker les images dans Supabase Storage"
```

Après déploiement, vérification manuelle :

1. Se connecter sur Render, ouvrir le profil, déposer un avatar.
2. Dans le navigateur, vérifier que l'image s'affiche et que son `src` contient
   une signature (`X-Amz-Signature`).
3. Redéployer le service, recharger : l'image est toujours visible.
4. Vérifier dans Supabase Storage que l'objet existe sous
   `avatars/{user_id}/...`.

---

## Tâche 5 — Comptes testeurs et guide

**Fichiers :**
- `app/Console/Commands/CreateTestUsers.php`
- `tests/Feature/CreateTestUsersCommandTest.php`
- `docs/guide-testeur.md`

### 5.1 Créer la commande

```bash
php artisan make:command CreateTestUsers
```

Signature :

```php
protected $signature = 'feedback:testers
    {--company= : ID de l’entreprise de démonstration}
    {--password= : Mot de passe commun (tests uniquement)}
    {--reset-passwords : Régénère les mots de passe existants}';
```

Comportement :

1. Créer les rôles manquants : `admin-company`, `accountant`, `employee`.
2. Trouver ou créer l'entreprise `FIDUCIA Démo` (`slug=fiducia-demo`,
   `short_name=DEMO`, `currency=XOF`, `timezone=Africa/Abidjan`,
   `is_active=true`). Si `--company` est fourni, l'utiliser après vérification.
3. Récupérer tous les modules actifs (`SystemModule::where('is_active', true)`).
4. Créer ou mettre à jour trois comptes, sans OTP et sans changement de mot de
   passe forcé :

| Nom | E-mail | Rôle Spatie | Rôle pivot |
|---|---|---|---|
| Test Administration | `test-admin@fiducia-africa.test` | `admin-company` | `admin` |
| Test Comptabilité | `test-compta@fiducia-africa.test` | `accountant` | `accountant` |
| Test Consultation | `test-lecture@fiducia-africa.test` | `employee` | `employee` |

Pour chaque compte :

```php
$user = User::firstOrNew(['email' => $email]);
if (! $user->exists || $reset) {
    $user->password = Hash::make($password);
}
$user->fill([
    'name' => $name,
    'email_verified_at' => now(),
    'is_active' => true,
    'is_support_account' => false,
    'must_change_password' => false,
    'first_login_otp_required' => false,
]);
$user->first_login_otp_verified_at = now();
$user->save();

$user->companies()->syncWithoutDetaching([
    $company->id => ['role' => $pivotRole, 'is_active' => true],
]);
$user->syncRoles([$requestedRole]);
```

Permissions modules :

- `test-admin` : `can_view`, `can_create`, `can_edit`, `can_delete` à `true` ;
- `test-compta` : `can_view`, `can_create`, `can_edit` à `true` ;
- `test-lecture` : `can_view` seul à `true`.

Le mot de passe est généré par `Str::password(14)` si `--password` est absent.
Afficher un tableau avec les trois e-mails et les mots de passe générés, et un
avertissement : « Ne pas committer ces mots de passe ; les transmettre par un
canal privé. »

### 5.2 Tester la commande

`tests/Feature/CreateTestUsersCommandTest.php` :

- `RefreshDatabase` ;
- créer un module actif `hr` (même structure que
  `CompanyUserManagementAuthorizationTest::makeModule`) ;
- lancer :

```php
$this->artisan('feedback:testers', ['--password' => 'TestPass123!'])
    ->assertSuccessful();
```

- vérifier : entreprise `fiducia-demo`, trois utilisateurs, rôles Spatie,
  `email_verified_at` non nul, `is_active` vrai, `first_login_otp_required`
  faux, modules attachés, `Hash::check('TestPass123!', $user->password)` vrai
  pour les trois.
- relancer sans `--reset-passwords` : les mots de passe existants ne changent
  pas.

Lancer `php artisan test --filter=CreateTestUsersCommandTest`.

### 5.3 Créer le guide testeur

`docs/guide-testeur.md` doit contenir :

- URL : `https://fiducia-erp.onrender.com/login` ;
- règle de réveil : si la page met 30 à 90 secondes, attendre, ne pas
  recharger en boucle ;
- comptes : les trois e-mails ci-dessus, avec la mention « mot de passe remis
  séparément, jamais dans ce document » ;
- cinq scénarios, chacun avec étapes, résultat attendu et quoi noter :
  1. connexion et tableau de bord ;
  2. création/modification d'une fiche entreprise ;
  3. ajout d'un employé ;
  4. saisie d'une opération comptable ;
  5. consultation d'un rapport ou export.
- procédure d'avis : menu « Donner mon avis », catégorie, note, page, message ;
  demander l'action faite, le résultat attendu, le résultat obtenu, et
  l'heure approximative ;
- consigne de ne pas saisir de données personnelles réelles dans l'entreprise
  de démonstration.

### 5.4 Créer les comptes réels depuis le conteneur OCI

Le PHP local n'a pas `pdo_pgsql` ; le conteneur OCI, lui, a le pilote
PostgreSQL et Composer. Utiliser le VPS **avant** de l'arrêter (tâche 7) :

```bash
# 1. Pousser le code pour que le dépôt OCI puisse le récupérer.
git push origin main

# 2. Mettre à jour le dépôt sur le VPS.
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'cd /opt/fiducia-erp && git fetch origin && git checkout main && git pull --ff-only'

# 3. Copier la nouvelle commande dans le conteneur et rafraîchir l'autoload.
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker cp /opt/fiducia-erp/app/Console/Commands/CreateTestUsers.php fiducia-erp-app-1:/var/www/html/app/Console/Commands/CreateTestUsers.php && sudo docker exec -w /var/www/html fiducia-erp-app-1 composer dump-autoload -o'

# 4. Exécuter la commande : elle utilise la base Supabase du conteneur.
ssh -it -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker exec -it fiducia-erp-app-1 php artisan feedback:testers'
```

Noter les mots de passe générés affichés par la commande et les transmettre
par un canal privé. Ne pas les écrire dans le dépôt. Vérifier ensuite une
connexion réelle sur Render avec `test-admin@fiducia-africa.test`.

Si le conteneur n'est plus disponible, alternative : installer
`php8.5-pgsql` localement, puis exécuter la commande avec les variables `DB_*`
de Render dans un fichier temporaire `chmod 600`, supprimé après usage.

### 5.5 Committer

```bash
php artisan test --filter=CreateTestUsersCommandTest
./vendor/bin/pint --dirty
git add app/Console/Commands/CreateTestUsers.php tests/Feature/CreateTestUsersCommandTest.php docs/guide-testeur.md
git commit -m "feat(test): comptes testeurs et guide de prise en main"
```

---

## Tâche 6 — Maintien en veille : GitHub Actions + UptimeRobot

**Fichiers :**
- `.github/workflows/keep-render-awake.yml`

### 6.1 Créer le workflow

```yaml
name: Keep Render awake

on:
  schedule:
    - cron: '*/5 * * * *'
  workflow_dispatch:

permissions: {}

jobs:
  ping:
    runs-on: ubuntu-latest
    steps:
      - name: Ping the health endpoint
        run: curl -fsS --max-time 30 https://fiducia-erp.onrender.com/up
```

Le workflow ne contient aucun secret. Il ne s'exécute que sur la branche par
défaut (`main`).

### 6.2 Pousser et déclencher une première fois

```bash
git add .github/workflows/keep-render-awake.yml
git commit -m "ci: maintenir le service Render éveillé"
git push origin main
gh workflow run keep-render-awake.yml
gh run list --workflow=keep-render-awake.yml --limit 3
```

Vérifier dans le log que `curl` renvoie un code 200 (pas d'erreur `-f`).

### 6.3 Configurer UptimeRobot

À faire par le propriétaire :

1. Créer un compte gratuit sur UptimeRobot.
2. Ajouter un moniteur **HTTP(s)** :
   - nom : `FIDUCIA ERP — Render`
   - URL : `https://fiducia-erp.onrender.com/up`
   - intervalle : **5 minutes**
   - contact d'alerte : l'e-mail du propriétaire.
3. Attendre le premier contrôle et vérifier l'état **UP**.
4. Vérifier que l'alerte e-mail est activée.

Le moniteur UptimeRobot est le mécanisme principal ; GitHub Actions est le
filet de sécurité. Les deux sont volontairement redondants.

---

## Tâche 7 — Arrêter le VPS OCI sans le détruire

> **Ne pas exécuter cette tâche avant la 5.4** : le conteneur OCI sert à créer
> les comptes testeurs avec le pilote PostgreSQL.

**Fichiers :**
- `docs/guide-technique.md`

### 7.1 Identifier le répertoire et les volumes

```bash
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker inspect fiducia-erp-app-1 --format "{{index .Config.Labels \"com.docker.compose.project.working_dir\"}}"'
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker volume ls | grep fiducia'
```

Noter le répertoire (`/home/ubuntu/...`) et vérifier que les volumes existent.

### 7.2 Arrêter les conteneurs

```bash
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'cd <répertoire> && sudo docker compose -f docker-compose.prod.yml down'
```

**Ne pas utiliser `-v`.** Ne pas supprimer l'instance, les volumes ni la clé
SSH.

### 7.3 Vérifier

```bash
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker ps --format "{{.Names}}" | grep fiducia || echo "aucun conteneur fiducia"'
ssh -i ~/.ssh/zephyr_key ubuntu@147.15.142.155 \
  'sudo docker volume ls | grep fiducia'
curl -s -o /dev/null -w "%{http_code}\n" --max-time 15 https://147-15-142-155.sslip.io/login || true
```

Attendu : aucun conteneur `fiducia`, volumes toujours présents, l'ancienne URL
ne répond plus.

### 7.4 Documenter le redémarrage

Dans `docs/guide-technique.md`, remplacer « OCI (secours) fonctionne » par :

- OCI est arrêté depuis le 2026-12-04 ;
- l'instance et les volumes sont conservés ;
- redémarrage : `cd <répertoire> && sudo docker compose -f docker-compose.prod.yml up -d` ;
- vérifier ensuite `/up` et la connexion sur l'adresse sslip.

### 7.5 Committer

```bash
git add docs/guide-technique.md
git commit -m "docs(oci): consigner l'arrêt du secours et sa procédure de redémarrage"
```

---

## Tâche 8 — Vérification finale et déploiement

### 8.1 Vérifications locales

```bash
php artisan test
npm run build
./vendor/bin/pint --dirty
```

Attendu : toute la suite passe, build OK, aucun fichier modifié par Pint.

### 8.2 Pousser et attendre le déploiement Render

```bash
git push origin main
curl -s -o /dev/null -w "%{http_code}\n" --max-time 120 https://fiducia-erp.onrender.com/up
curl -s -o /dev/null -w "%{http_code}\n" --max-time 120 https://fiducia-erp.onrender.com/login
```

Attendu : `200` pour les deux. Si Render redéploie, attendre la fin du build.

### 8.3 Vérifications fonctionnelles manuelles

1. Connexion `test-admin@fiducia-africa.test` → tableau de bord.
2. Parcours des cinq scénarios du guide.
3. Envoi d'un avis depuis `/feedback` → toast de succès.
4. Connexion super-admin → `/super-admin/feedback` → l'avis apparaît.
5. « Marquer lu » puis « Archiver » → statut mis à jour.
6. Dépôt d'un avatar → image visible, URL signée.
7. Redéploiement Render → avatar toujours visible.
8. UptimeRobot : état UP, dernier contrôle < 6 minutes.
9. GitHub Actions : dernier run réussi.
10. VPS : aucun conteneur `fiducia`, volumes présents, SSH OK.

### 8.4 Preuves à fournir

- Sortie de `php artisan test` (nombre de tests, 0 échec).
- Sortie de `npm run build`.
- Code HTTP de `/up` et `/login`.
- Capture ou description de l'avis visible dans `/super-admin/feedback`.
- Log du workflow GitHub Actions.
- État UP d'UptimeRobot et heure du dernier contrôle.
- Sortie `docker ps` / `docker volume ls` sur le VPS.

---

## Rollback

- **Feedback** : revenir au commit précédent et `php artisan migrate:rollback
  --step=1` si la table doit être retirée. Les avis sont des données de test ;
  ne pas supprimer la table en production sans sauvegarde.
- **Stockage** : remettre `UPLOADS_DISK=public` et retirer les variables
  `AWS_*` dans Render. Les objets Supabase restent dans le bucket ; ne pas
  supprimer le bucket.
- **Veille** : désactiver le moniteur UptimeRobot et le workflow GitHub
  Actions si le bruit opérationnel devient gênant.
- **VPS** : `docker compose -f docker-compose.prod.yml up -d` dans le
  répertoire documenté.

## Ce qui n'est pas dans ce plan

- Les captures d'écran jointes aux avis (nécessiterait un champ fichier et une
  politique de rétention).
- La migration des anciens avatars Render/OCI (aucun fichier critique).
- Un domaine personnalisé.
- Les notifications e-mail à chaque avis.
