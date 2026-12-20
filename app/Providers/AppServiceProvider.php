<?php

namespace App\Providers;

use App\Contracts\DocumentoPdfRenderer;
use App\Interfaces\BrowserClientInterface;
use App\Interfaces\GeocodingServiceInterface;
use App\Models\Cliente;
use App\Models\ClienteGarantia;
use App\Models\Cotizacion;
use App\Models\DocumentoGenerado;
use App\Models\DocumentoPlantilla;
use App\Models\DocumentoPlantillaVersion;
use App\Models\Permission;
use App\Models\ProductoCrediticio;
use App\Models\ProductoVersion;
use App\Policies\CotizacionPolicy;
use App\Policies\DocumentoGeneradoPolicy;
use App\Policies\DocumentoPlantillaPolicy;
use App\Policies\ProductoCrediticioPolicy;
use App\Policies\ProductoVersionPolicy;
use App\Services\Communications\ChannelRegistry;
use App\Services\Communications\CommunicationEventCatalog;
use App\Services\Communications\Drivers\EmailChannelDriver;
use App\Services\Communications\Drivers\LabsMobileSmsChannelDriver;
use App\Services\Communications\Drivers\MetaWhatsAppChannelDriver;
use App\Services\Documentos\BrowsershotDocumentoPdfRenderer;
use App\Services\GeocodingService;
use App\Services\Scrapers\BrowserClientService;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ServiceProvider;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        \Illuminate\Database\Connection::resolverFor('mysql', fn (...$args) => new \App\Database\MySqlConnection(...$args));
        \Illuminate\Database\Connection::resolverFor('mariadb', fn (...$args) => new \App\Database\MariaDbConnection(...$args));
        $this->app->bind(\App\Services\SICs\SicGateway::class, \App\Services\SICs\CirculoSandboxGateway::class);
        if ($this->app->environment('e2e') && config('sic.e2e_fixtures')) {
            $this->app->bind(\App\Services\SICs\SicGateway::class, \Tests\Support\SicFixtureGateway::class);
        }
        $this->app->bind(HttpClientInterface::class, function () {
            return HttpClient::create([
                'timeout' => 60,
                'verify_host' => false,
            ]);
        });
        $this->app->bind(BrowserClientInterface::class, BrowserClientService::class);
        $this->app->bind(GeocodingServiceInterface::class, GeocodingService::class);
        $this->app->bind(DocumentoPdfRenderer::class, BrowsershotDocumentoPdfRenderer::class);
        $this->app->singleton(ChannelRegistry::class, fn ($app) => new ChannelRegistry([
            $app->make(EmailChannelDriver::class),
            $app->make(LabsMobileSmsChannelDriver::class),
            $app->make(MetaWhatsAppChannelDriver::class),
        ]));
        $this->app->singleton(CommunicationEventCatalog::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        foreach (['document-preview', 'document-resources'] as $limiter) {
            \Illuminate\Support\Facades\RateLimiter::for($limiter, fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->user()?->id ?? $request->ip())
                ->response(fn ($request, $headers) => response()->json(['message' => 'Ha realizado demasiadas solicitudes. Espere un minuto e inténtelo nuevamente.'], 429, $headers)));
        }
        \Illuminate\Support\Facades\RateLimiter::for('communication-outbound-test', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by($request->user()?->id ?? $request->ip())
            ->response(fn ($request, $headers) => $request->expectsJson()
                ? response()->json(['message' => 'Ha realizado demasiadas solicitudes. Espere un minuto e inténtelo nuevamente.'], 429, $headers)
                : response('Ha realizado demasiadas solicitudes. Espere un minuto e inténtelo nuevamente.', 429, $headers)));
        \Illuminate\Support\Facades\RateLimiter::for('communication-webhooks', fn ($request) => \Illuminate\Cache\RateLimiting\Limit::perMinute(120)->by($request->ip()));
        Gate::policy(ProductoCrediticio::class, ProductoCrediticioPolicy::class);
        Gate::policy(ProductoVersion::class, ProductoVersionPolicy::class);
        Gate::policy(DocumentoPlantilla::class, DocumentoPlantillaPolicy::class);
        Gate::policy(DocumentoPlantillaVersion::class, DocumentoPlantillaPolicy::class);
        Gate::policy(Cotizacion::class, CotizacionPolicy::class);
        Gate::policy(DocumentoGenerado::class, DocumentoGeneradoPolicy::class);
        Relation::morphMap([
            'cotizaciones' => Cotizacion::class,
            'solicitud_paquetes' => \App\Models\SolicitudPaquete::class,
            'solicitudes' => \App\Models\Solicitud::class,
            'solicitud_revisiones' => \App\Models\SolicitudRevision::class,
            'clientes' => Cliente::class,
            'cliente_garantias' => ClienteGarantia::class,
        ]);

        // Global administrators bypass team-scoped permissions.
        Gate::before(function ($user, $ability) {
            return $user->is_super_admin ? true : null;
        });

        // `artisan test` boots the application once before PHPUnit applies its
        // isolated database environment. Avoid touching the configured app DB.
        if ($this->app->runningInConsole() && ($_SERVER['argv'][1] ?? null) === 'test') {
            return;
        }

        // Checks for table existence before registering policies
        if (Schema::hasTable('permissions')) {
            $permissions = Permission::all();

            foreach ($permissions as $permission) {
                Gate::define($permission->name, function ($user) use ($permission) {
                    return $user->hasPermissionTo($permission->name);
                });
            }
        }
    }
}
