<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Models\BrandingSetting;
use BezhanSalleh\FilamentShield\FilamentShieldPlugin;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\VerifyCsrfToken;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Blade;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use Throwable;

class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            // Path '/' = panel en la raíz. URLs limpias: /, /login, /dashboard, /users.
            // El sistema es 100% panel admin, sin frontend público (decisión de la plantilla).
            ->path('/')
            ->login()
            ->profile()
            // ── Branding dinámico desde BrandingSetting ─────────────────────
            // Cada proyecto que herede la plantilla configura su logo,
            // favicon y color desde el panel sin tocar código.
            ->brandName(fn (): string => env('APP_BRAND_NAME', config('app.name', 'Olympo')))
            ->brandLogo(fn (): ?string => self::brandingValue('logoUrl'))
            ->darkModeBrandLogo(fn (): ?string => self::brandingValue('logoUrl'))
            ->brandLogoHeight('2.5rem')
            ->favicon(fn (): ?string => self::brandingValue('faviconUrl'))
            ->colors([
                'primary' => self::primaryColorPalette(),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\\Filament\\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\\Filament\\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\\Filament\\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            // ── Orden e iconos del menú lateral (lo más usado primero) ──────
            ->navigationGroups([
                NavigationGroup::make('Caja')->icon('heroicon-o-shopping-cart'),
                NavigationGroup::make('Cocina')->icon('heroicon-o-fire'),
                NavigationGroup::make('Menú')->icon('heroicon-o-book-open'),
                NavigationGroup::make('Fiscal')->icon('heroicon-o-calculator'),
                NavigationGroup::make('Facturación')->icon('heroicon-o-document-check'),
                NavigationGroup::make('Administración')->icon('heroicon-o-users'),
                NavigationGroup::make('Sistema')->icon('heroicon-o-cog-6-tooth'),
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                VerifyCsrfToken::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ])
            ->plugins([
                FilamentShieldPlugin::make()
                    ->navigationGroup('Administración')
                    ->navigationSort(2),
            ])
            // Aviso del pago mensual del sistema: franja arriba del contenido,
            // solo para quien tenga `VerAvisoPago` (el gerente). El propio
            // componente decide si se dibuja; acá solo se engancha.
            ->renderHook(
                PanelsRenderHook::PAGE_START,
                fn (): string => Blade::render('@livewire(\'aviso-pago-mensual\')'),
            )
            // Sin databaseNotifications(): nada en el sistema manda notificaciones
            // a la base (todo son avisos en pantalla), y la campanita consultaba
            // al servidor cada 30 s en cada pestaña abierta, todo el día. Si
            // algún día se necesitan, volver a activarla con su polling.
            ->globalSearchKeyBindings(['command+k', 'ctrl+k'])
            ->sidebarCollapsibleOnDesktop();
    }

    /**
     * Lee un atributo del singleton BrandingSetting con tolerancia a errores.
     *
     * Si la migración aún no se ha corrido (por ejemplo, durante el primer
     * `migrate` del setup), evitamos que Filament muera intentando leer
     * la tabla. En ese caso retornamos null y Filament usa su default.
     */
    private static function brandingValue(string $atributo): ?string
    {
        try {
            $valor = BrandingSetting::current()->{$atributo} ?? null;

            return is_string($valor) && $valor !== '' ? $valor : null;
        } catch (Throwable) {
            return null;
        }
    }

    /**
     * Genera la paleta de colores para Filament a partir del color
     * primario configurado en BrandingSetting. Si falla, usa Amber.
     *
     * @return array<int|string, string>
     */
    private static function primaryColorPalette(): array
    {
        try {
            $hex = BrandingSetting::current()->primary_color;

            if (is_string($hex) && preg_match('/^#[0-9a-f]{6}$/i', $hex) === 1) {
                return Color::hex($hex);
            }
        } catch (Throwable) {
            // Tabla aún no migrada; usamos default.
        }

        return Color::Amber;
    }
}
