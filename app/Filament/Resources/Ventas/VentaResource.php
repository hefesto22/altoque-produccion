<?php

declare(strict_types=1);

namespace App\Filament\Resources\Ventas;

use App\Domain\Exceptions\RestauranteException;
use App\Filament\Pages\PuntoDeVenta;
use App\Filament\Resources\Ventas\Pages\ListVentas;
use App\Models\Factura;
use App\Models\Venta;
use App\Services\Facturacion\FacturacionSarService;
use App\Services\Impresion\ColaImpresionService;
use App\Services\Pos\VentaService;
use App\Support\Acceso;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\BulkAction;
use Filament\Forms\Components\Placeholder;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\ToggleButtons;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Enums\FontFamily;
use Filament\Support\Enums\Width;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;

class VentaResource extends Resource
{
    protected static ?string $model = Venta::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-banknotes';

    protected static ?string $modelLabel = 'Venta';

    protected static ?string $pluralModelLabel = 'Ventas';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): ?string
    {
        return 'Caja';
    }

    /** Las ventas se registran desde el POS, no desde el CRUD. */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([]);
    }

    /** Columnas explícitas + eager loading del cajero (sin N+1). */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->select(['id', 'tipo', 'forma_pago', 'banco', 'numero_recibo', 'rtn_cliente', 'nombre_cliente', 'gravado', 'exento', 'isv', 'total', 'cajero_id', 'corte_caja_id', 'pagada', 'vendida_at'])
            // comanda va sin restricción de columnas: es latestOfMany() y su
            // JOIN interno hace ambiguo un "venta_id" sin prefijo de tabla.
            ->with(['cajero:id,name', 'factura', 'comanda', 'corte:id,estado']);
    }

    public static function table(Table $table): Table
    {
        return $table
            // El listado se refresca solo: las ventas que registra la caja
            // aparecen sin recargar la página (pedido del restaurante).
            ->poll('10s')
            ->columns([
                // Diseño compacto (2026-11-19): la tabla tenía 11 columnas y
                // obligaba a scroll horizontal. Lo secundario va como segunda
                // línea gris de la columna principal, no como columna aparte.
                TextColumn::make('vendida_at')
                    ->label('Fecha')
                    ->dateTime('d/m/Y')
                    ->description(fn (Venta $record): string => $record->vendida_at->format('H:i').' · '.($record->cajero->name ?? '—'))
                    ->sortable(),
                // Documento: el número y, debajo, qué es. Junta las columnas
                // Tipo, Recibo y Factura — en cada venta solo una de las dos
                // numeraciones tiene valor.
                TextColumn::make('documento')
                    ->label('Documento')
                    ->state(fn (Venta $record): ?string => $record->factura->numero ?? $record->numero_recibo)
                    ->description(fn (Venta $record): string => ucfirst($record->tipo)
                        .($record->factura?->anulada ? ' · anulada' : '')
                        .($record->pagada ? '' : ' · por cobrar'))
                    ->fontFamily(FontFamily::Mono)
                    ->placeholder('Sin documento')
                    ->searchable(query: function (Builder $query, string $search): void {
                        $query->where('ventas.numero_recibo', 'ilike', '%'.$search.'%')
                            ->orWhereHas('factura', fn (Builder $factura): Builder => $factura->where('numero', 'ilike', '%'.$search.'%'));
                    }),
                // Cliente: nombre arriba, RTN abajo. El buscador encuentra por
                // cualquiera de los dos (pedido del restaurante: juntar las
                // facturas de un cliente fijo para reimprimirlas de un saque).
                TextColumn::make('nombre_cliente')
                    ->label('Cliente')
                    ->placeholder('—')
                    // Una línea: un nombre largo se corta y se lee entero al
                    // pasar el mouse, en vez de estirar la fila a tres renglones.
                    ->limit(28)
                    ->tooltip(fn (Venta $record): ?string => mb_strlen((string) $record->nombre_cliente) > 28 ? $record->nombre_cliente : null)
                    ->description(fn (Venta $record): ?string => $record->rtn_cliente)
                    ->searchable(query: function (Builder $query, string $search): void {
                        // Filament ya envuelve esto en su propio grupo OR con
                        // las demás columnas buscables.
                        $query->where('ventas.nombre_cliente', 'ilike', '%'.$search.'%');

                        // El RTN se guarda sin guiones y la gente lo dicta
                        // con guiones o espacios: se compara solo por dígitos.
                        // Con menos de 4 dígitos coincidiría con casi todo.
                        $digitos = (string) preg_replace('/\D+/', '', $search);

                        if (strlen($digitos) >= 4) {
                            $query->orWhere('ventas.rtn_cliente', 'like', '%'.$digitos.'%');
                        }
                    })
                    ->toggleable(),
                TextColumn::make('forma_pago')->label('Pago')->badge()
                    ->formatStateUsing(fn (?string $state): string => ucfirst((string) $state))
                    // Debajo: el banco y, si el pago se corrigió, con qué se
                    // EMITIÓ la factura (snapshot). Antes era la columna
                    // "Pago original", vacía en casi todas las filas.
                    ->description(function (Venta $record): ?string {
                        $emitida = $record->factura?->forma_pago;
                        $corregida = $emitida !== null && $emitida !== $record->forma_pago;

                        $partes = array_filter([
                            $record->banco,
                            $corregida ? 'Emitida: '.ucfirst((string) $emitida) : null,
                        ]);

                        return $partes === [] ? null : implode(' · ', $partes);
                    })
                    ->tooltip(fn (): ?string => Acceso::puede('CorregirPago') ? 'Clic para corregir (control interno)' : null)
                    // Clic en el badge = corregir el método (control interno, auditado).
                    // No altera la factura ni el desglose fiscal. Un solo método
                    // asume el total completo; "Mixto" reparte el total entre
                    // métodos (mismos tres montos + banco que el cobro del POS)
                    // y el servicio valida que la suma cuadre al centavo.
                    ->action(
                        Action::make('corregir_pago')
                            ->modalHeading('Corregir forma de pago (control interno)')
                            ->modalDescription(fn (Venta $record): string => 'Total: L. '.number_format((float) $record->total, 2).' — con un solo método, ese asume el total completo; con mixto, los montos deben sumar exactamente ese total. La factura NO se altera; solo el registro interno.'
                                .($record->corte?->estado === 'cerrado'
                                    ? ' ⚠️ El turno de esta venta YA CERRÓ: el desglose de ese corte no se recalcula.'
                                    : ''))
                            ->fillForm(function (Venta $record): array {
                                // Si ya es mixto, precarga los montos actuales para
                                // ajustar sobre lo que hay (no arrancar de cero).
                                $pagos = $record->forma_pago === 'mixto'
                                    ? $record->pagos()->get(['metodo', 'banco', 'monto'])
                                    : collect();

                                return [
                                    'forma_pago'          => $record->forma_pago,
                                    'banco'               => $record->banco ?? $pagos->whereNotNull('banco')->first()?->banco,
                                    'mixto_efectivo'      => $pagos->firstWhere('metodo', 'efectivo')?->monto,
                                    'mixto_tarjeta'       => $pagos->firstWhere('metodo', 'tarjeta')?->monto,
                                    'mixto_transferencia' => $pagos->firstWhere('metodo', 'transferencia')?->monto,
                                ];
                            })
                            ->schema([
                                Select::make('forma_pago')
                                    ->label('Forma de pago')
                                    ->options([
                                        'efectivo'      => 'Efectivo',
                                        'tarjeta'       => 'Tarjeta',
                                        'transferencia' => 'Transferencia',
                                        'mixto'         => 'Mixto (varios métodos)',
                                    ])
                                    ->required()
                                    ->live(),
                                // ── Montos del pago mixto (mismo esquema que el POS) ──
                                TextInput::make('mixto_efectivo')
                                    ->label('Efectivo')
                                    ->numeric()->minValue(0)->prefix('L.')
                                    ->live(debounce: 500)
                                    ->visible(fn (Get $get): bool => $get('forma_pago') === 'mixto'),
                                TextInput::make('mixto_tarjeta')
                                    ->label('Tarjeta')
                                    ->numeric()->minValue(0)->prefix('L.')
                                    ->live(debounce: 500)
                                    ->visible(fn (Get $get): bool => $get('forma_pago') === 'mixto'),
                                TextInput::make('mixto_transferencia')
                                    ->label('Transferencia')
                                    ->numeric()->minValue(0)->prefix('L.')
                                    ->live(debounce: 500)
                                    ->visible(fn (Get $get): bool => $get('forma_pago') === 'mixto'),
                                Placeholder::make('mixto_resumen')
                                    ->hiddenLabel()
                                    ->content(function (Get $get, Venta $record): string {
                                        $suma = round((float) $get('mixto_efectivo') + (float) $get('mixto_tarjeta') + (float) $get('mixto_transferencia'), 2);
                                        $total = round((float) $record->total, 2);
                                        $resta = round($total - $suma, 2);

                                        return match (true) {
                                            abs($resta) < 0.01 => '✅ Asignado L. '.number_format($suma, 2).' — cuadra con el total.',
                                            $resta > 0         => 'Asignado L. '.number_format($suma, 2).' — falta L. '.number_format($resta, 2),
                                            default            => '⚠️ Asignado L. '.number_format($suma, 2).' — se pasa por L. '.number_format(abs($resta), 2),
                                        };
                                    })
                                    ->visible(fn (Get $get): bool => $get('forma_pago') === 'mixto'),
                                Select::make('banco')
                                    ->label('Banco')
                                    ->helperText(fn (Get $get): ?string => $get('forma_pago') === 'mixto'
                                        ? 'Aplica a la parte con tarjeta o transferencia.'
                                        : null)
                                    ->options(array_combine(config('empresa.bancos', []), config('empresa.bancos', [])))
                                    ->required(fn (Get $get): bool => $get('forma_pago') === 'transferencia'
                                        || ($get('forma_pago') === 'mixto' && (float) $get('mixto_transferencia') > 0))
                                    ->visible(fn (Get $get): bool => in_array($get('forma_pago'), ['tarjeta', 'transferencia', 'mixto'], true)),
                            ])
                            ->visible(fn (Venta $record): bool => Acceso::puede('CorregirPago') && $record->pagada)
                            ->action(function (Venta $record, array $data): void {
                                abort_unless(Acceso::puede('CorregirPago'), 403);

                                $banco = $data['banco'] ?? null;

                                // En mixto, banco aplica a tarjeta/transferencia (igual
                                // que el POS). normalizarPagos descarta montos en cero
                                // y valida que la suma cuadre al centavo; si queda un
                                // solo método con monto, colapsa a ese método simple.
                                $pagos = $data['forma_pago'] === 'mixto' ? [
                                    ['metodo' => 'efectivo', 'monto' => (float) ($data['mixto_efectivo'] ?? 0)],
                                    ['metodo' => 'tarjeta', 'banco' => $banco, 'monto' => (float) ($data['mixto_tarjeta'] ?? 0)],
                                    ['metodo' => 'transferencia', 'banco' => $banco, 'monto' => (float) ($data['mixto_transferencia'] ?? 0)],
                                ] : null;

                                try {
                                    app(VentaService::class)->corregirPago($record, $data['forma_pago'], $banco, $pagos);
                                } catch (RestauranteException $e) {
                                    Notification::make()->title('No se pudo corregir')->body($e->getMessage())->danger()->send();

                                    return;
                                }

                                Notification::make()->title('Forma de pago corregida')->body('El cambio quedó en el Registro de Actividad.')->success()->send();
                            }),
                    )
                    ->toggleable(),
                // Gravado e ISV quedan a mano en el selector de columnas; el ISV
                // además va debajo del total.
                TextColumn::make('gravado')->label('Gravado')->money('HNL')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('isv')->label('ISV')->money('HNL')->alignEnd()->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('total')
                    ->label('Total')
                    ->money('HNL')
                    ->weight('bold')
                    ->alignEnd()
                    ->description(fn (Venta $record): string => 'ISV '.Number::format((float) $record->isv, precision: 2, locale: app()->getLocale()))
                    ->sortable(),
            ])
            ->filters([
                SelectFilter::make('tipo')->options(['recibo' => 'Recibo', 'factura' => 'Factura']),
                Filter::make('hoy')->label('Solo hoy')->query(fn (Builder $q): Builder => $q->whereDate('vendida_at', today())),
            ])
            ->defaultSort('vendida_at', 'desc')
            ->recordActions([
                Action::make('pdf')
                    ->label('Reimprimir')
                    ->icon('heroicon-o-printer')
                    ->iconButton()
                    ->tooltip('Reimprimir')
                    // Reimpresión (pedido del cliente): si la venta tiene
                    // comanda, pregunta qué imprimir — factura, comanda o
                    // ambas. Si no tiene (ventas viejas o flag apagado), va
                    // directo sin modal. Acá el modal no estorba: reimprimir
                    // es poco frecuente, a diferencia del cobro en el POS.
                    ->modalHeading('Reimprimir documentos')
                    ->modalDescription(fn (Venta $record): string => 'Factura '.($record->factura->numero ?? '').' · L. '.number_format((float) $record->total, 2))
                    ->modalIcon('heroicon-o-printer')
                    ->modalWidth(Width::Medium)
                    ->modalSubmitActionLabel('Imprimir')
                    ->schema(fn (Venta $record): array => $record->comanda === null ? [] : [
                        ToggleButtons::make('documento')
                            ->hiddenLabel()
                            ->options([
                                'factura' => 'Factura',
                                'comanda' => 'Comanda',
                                'ambas'   => 'Factura + comanda',
                            ])
                            ->icons([
                                'factura' => 'heroicon-o-document-text',
                                'comanda' => 'heroicon-o-fire',
                                'ambas'   => 'heroicon-o-document-duplicate',
                            ])
                            ->colors([
                                'factura' => 'primary',
                                'comanda' => 'warning',
                                'ambas'   => 'success',
                            ])
                            ->inline()
                            ->default('factura')
                            ->required(),
                    ])
                    // Imprime directo (HTML instantáneo por iframe, igual que el
                    // POS) — sin pestaña nueva ni esperar a Chromium. El PDF
                    // sigue disponible vía WhatsApp. Desde un dispositivo sin
                    // térmica pasa por la cola y lo saca la caja.
                    ->action(function (Venta $record, array $data, $livewire): void {
                        [$tipo, $id] = match ($data['documento'] ?? 'factura') {
                            'comanda' => ['comanda', $record->comanda?->id],
                            'ambas'   => ['documentos', $record->factura?->id],
                            default   => ['factura', $record->factura?->id],
                        };

                        if ($id === null) {
                            Notification::make()->title('Ese documento ya no existe')->warning()->seconds(3)->send();

                            return;
                        }

                        $url = app(ColaImpresionService::class)->enviar(
                            $tipo,
                            (int) $id,
                            'Reimpresión · Orden '.$record->numero_orden,
                            'L. '.number_format((float) $record->total, 2),
                        );

                        if ($url !== null) {
                            $livewire->dispatch('imprimir-factura', url: $url);

                            return;
                        }

                        Notification::make()
                            ->title('Mandado a la cola de la caja')
                            ->body('Se imprime desde el Punto de Venta de la computadora.')
                            ->success()
                            ->seconds(3)->send();
                    })
                    ->visible(fn (Venta $record): bool => $record->factura !== null),
                Action::make('whatsapp')
                    ->label('WhatsApp')
                    ->icon('heroicon-o-chat-bubble-left-right')
                    ->color('success')
                    ->iconButton()
                    ->tooltip('Enviar por WhatsApp')
                    ->url(fn (Venta $record): ?string => $record->factura?->urlWhatsApp(), shouldOpenInNewTab: true)
                    ->visible(fn (Venta $record): bool => $record->factura !== null),
                // Lo destructivo va en el menú ⋮: no queda a un clic
                // accidental al lado de reimprimir.
                ActionGroup::make([
                    Action::make('anular_corregir')
                        ->label('Anular y corregir')
                        ->icon('heroicon-o-arrow-path')
                        ->color('warning')
                        ->requiresConfirmation()
                        ->modalHeading('Anular y corregir')
                        ->modalDescription('Se anula esta factura (queda registrada con su motivo) y se reabre el pedido en el POS, ya cargado, para corregirlo y emitir una factura nueva.')
                        ->schema([
                            Textarea::make('motivo')->label('Motivo de la anulación')->required()->maxLength(255),
                        ])
                        ->visible(fn (Venta $record): bool => Acceso::puede('AnularFactura')
                            && $record->factura !== null
                            && ! $record->factura->anulada
                            && app(FacturacionSarService::class)->puedeAnular($record->factura))
                        ->action(function (Venta $record, array $data) {
                            abort_unless(Acceso::puede('AnularFactura'), 403);

                            app(FacturacionSarService::class)->anular($record->factura, $data['motivo'], (int) Auth::id());

                            Notification::make()->title('Factura anulada')->body('Corregí el pedido y volvé a facturar.')->success()->send();

                            return redirect(PuntoDeVenta::getUrl(['rehacer' => $record->id]));
                        }),
                    Action::make('anular')
                        ->label('Solo anular')
                        ->icon('heroicon-o-x-circle')
                        ->color('danger')
                        ->requiresConfirmation()
                        ->modalHeading('Anular factura')
                        ->modalDescription('La factura no se borra: queda registrada como anulada con su motivo. El correlativo SAR no se reutiliza.')
                        ->schema([
                            Textarea::make('motivo')->label('Motivo de anulación')->required()->maxLength(255),
                        ])
                        ->visible(fn (Venta $record): bool => Acceso::puede('AnularFactura')
                            && $record->factura !== null
                            && ! $record->factura->anulada
                            && app(FacturacionSarService::class)->puedeAnular($record->factura))
                        ->action(function (Venta $record, array $data): void {
                            abort_unless(Acceso::puede('AnularFactura'), 403);

                            app(FacturacionSarService::class)->anular($record->factura, $data['motivo'], (int) Auth::id());

                            Notification::make()->title('Factura anulada')->success()->send();
                        }),
                ])
                    ->label('Anular')
                    ->tooltip('Anular')
                    ->icon('heroicon-m-ellipsis-vertical')
                    ->color('gray'),
            ])
            // Mismo tope que una tanda de la caja: pasado eso, la casilla de
            // seleccionar se apaga sola en la tabla.
            ->maxSelectableRecords(ColaImpresionService::MAX_TANDA)
            ->toolbarActions([
                BulkAction::make('imprimir_facturas')
                    ->label('Imprimir facturas')
                    ->icon('heroicon-o-printer')
                    // Solo se necesitan los ids: sin traer modelos ni sus
                    // relaciones (factura, comanda, corte) por cada fila.
                    ->fetchSelectedRecords(false)
                    ->deselectRecordsAfterCompletion()
                    ->action(function (Builder $selectedRecordsQuery, $livewire): void {
                        $ventaIds = $selectedRecordsQuery->pluck('ventas.id');

                        $facturaIds = Factura::query()
                            ->whereIn('venta_id', $ventaIds)
                            ->pluck('id')
                            ->map(static fn (mixed $id): int => (int) $id)
                            ->values()
                            ->all();

                        $sinFactura = $ventaIds->count() - count($facturaIds);

                        if ($facturaIds === []) {
                            Notification::make()
                                ->title('Nada que imprimir')
                                ->body('Ninguna de las ventas seleccionadas tiene factura.')
                                ->warning()->seconds(4)->send();

                            return;
                        }

                        // Un solo documento con todas, en orden de emisión.
                        $envio = app(ColaImpresionService::class)->enviarFacturas($facturaIds);

                        if ($envio['cantidad'] === 0) {
                            Notification::make()
                                ->title('No se pudo preparar la impresión')
                                ->body('Intentá de nuevo en un momento.')
                                ->danger()->seconds(4)->send();

                            return;
                        }

                        $omitidas = $sinFactura > 0 ? " Se omitieron {$sinFactura} sin factura." : '';

                        if ($envio['url'] !== null) {
                            $livewire->dispatch('imprimir-factura', url: $envio['url']);

                            Notification::make()
                                ->title("Imprimiendo {$envio['cantidad']} factura(s)")
                                ->body(trim('Salen en un solo documento, de la más vieja a la más nueva.'.$omitidas))
                                ->success()->seconds(4)->send();

                            return;
                        }

                        Notification::make()
                            ->title("{$envio['cantidad']} factura(s) mandadas a la cola de la caja")
                            ->body(trim('Se imprimen desde el Punto de Venta de la computadora.'.$omitidas))
                            ->success()->seconds(4)->send();
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListVentas::route('/'),
        ];
    }
}
