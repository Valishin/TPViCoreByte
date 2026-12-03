<?php

namespace App\Services\Fiscal;

use App\Enums\CashSessionStatus;
use App\Enums\TicketStatus;
use App\Enums\TicketType;
use App\Models\AuditLog;
use App\Models\CashSession;
use App\Models\FiscalRecord;
use App\Models\Setting;
use App\Models\Ticket;
use App\Services\Tickets\NumberingRecovery;
use App\Support\AllowedInReadOnly;
use App\Support\DocumentNumber;
use App\Support\FiscalQuarter;
use App\Support\Format;
use Barryvdh\DomPDF\Facade\Pdf;
use DOMDocument;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Exportación de datos fiscales por rango de fechas: tickets (con líneas y
 * desglose de IVA), rectificativos y cierres Z, en CSV y PDF dentro de un ZIP.
 *
 * Debe funcionar SIEMPRE, también en modo solo consulta: solo lee datos.
 */
#[AllowedInReadOnly]
class FiscalExportService
{
    /**
     * Exporta los días $from a $to, ambos completos (00:00:00 a 23:59:59, hora
     * peninsular). De los dos argumentos solo cuenta la fecha, no la hora.
     *
     * @return string ruta absoluta del ZIP generado
     */
    public function export(Carbon $from, Carbon $to): string
    {
        $from = Carbon::parse($from->toDateString(), DocumentNumber::timezone())->startOfDay();
        $to = Carbon::parse($to->toDateString(), DocumentNumber::timezone())->endOfDay();
        // Las fechas se guardan en la zona de la aplicación y sin zona en la columna.
        $period = [$from->copy()->setTimezone(config('app.timezone')), $to->copy()->setTimezone(config('app.timezone'))];

        $tickets = Ticket::query()->whereBetween('issued_at', $period)
            ->with(['lines', 'payments', 'issuedBy', 'rectifiedTicket', 'replacedTicket', 'exchangedBy'])
            ->orderBy('issued_at')->orderBy('id')->get();
        $closures = CashSession::query()->where('status', CashSessionStatus::Closed)->whereBetween('closed_at', $period)
            ->with(['openedBy', 'closedBy'])->orderBy('z_year')->orderBy('z_number')->get();

        $dir = storage_path('app/private/exports');
        if (! is_dir($dir)) {
            mkdir($dir, 0775, true);
        }
        // En disco, con un sufijo único: dos exportaciones a la vez no se pisan.
        $path = $dir.'/'.basename(self::fileName($from, $to), '.zip').'_'.now()->format('His').'-'.Str::lower(Str::random(6)).'.zip';

        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('No se ha podido crear el ZIP.');
        }

        $simplified = $tickets->where('type', TicketType::Simplified);
        // Facturas completas: directas (F1) y canjes de tickets (F3, art. 15.6).
        $invoices = $tickets->whereIn('type', [TicketType::Invoice, TicketType::InvoiceExchange]);
        $rectifying = $tickets->whereIn('type', [TicketType::Rectifying, TicketType::InvoiceRectifying]);
        // Totales de IVA sin los canjes: su ticket ya está en el periodo en que se emitió.
        // Sin canjes (ya contó su ticket) ni anulados (emitidos por error, sin venta: RRSIF 11.1).
        $taxable = $tickets->reject(fn (Ticket $t) => $t->type === TicketType::InvoiceExchange || $t->status === TicketStatus::Annulled);

        $zip->addFromString('tickets.csv', $this->csv($this->ticketRows($simplified)));
        $zip->addFromString('facturas.csv', $this->csv($this->ticketRows($invoices, invoice: true)));
        $zip->addFromString('rectificativos.csv', $this->csv($this->ticketRows($rectifying, rectifying: true)));
        $zip->addFromString('lineas.csv', $this->csv($this->lineRows($tickets)));
        $zip->addFromString('desglose_iva.csv', $this->csv($this->vatRows($tickets)));
        $zip->addFromString('cierres_z.csv', $this->csv($this->closureRows($closures)));

        // Registros de facturación VERI*FACTU generados en el periodo (RRSIF 8.2.f
        // y OM 7.k: exportables con su contenido íntegro), con su estado en la AEAT.
        $records = FiscalRecord::query()->whereBetween('created_at', $period)->with('state.submission')->orderBy('id')->get();
        if ($records->isNotEmpty()) {
            $zip->addFromString('registros_verifactu.csv', $this->csv($this->recordRows($records)));
            $zip->addFromString('registros_verifactu.xml', $this->recordsXml($records));
        }

        $data = [
            'settings' => Setting::current(),
            'from' => $from, 'to' => $to,
            'simplified' => $simplified, 'invoices' => $invoices, 'rectifying' => $rectifying, 'closures' => $closures,
            'vatTotals' => $this->vatTotals($taxable),
        ];
        // Subconjunto de fuentes: solo los caracteres usados (como en la factura).
        $zip->addFromString('tickets.pdf', Pdf::loadView('pdf.fiscal-tickets', $data)->setPaper('a4', 'landscape')->setOption('isFontSubsettingEnabled', true)->output());
        $zip->addFromString('cierres_z.pdf', Pdf::loadView('pdf.fiscal-closures', $data)->setPaper('a4')->setOption('isFontSubsettingEnabled', true)->output());
        $zip->addFromString('LEEME.txt', $this->readme($from, $to, $simplified->count(), $rectifying->count(), $closures->count(), $invoices->count(), $records->count()));
        $zip->close();

        return $path;
    }

    /**
     * Nombre de la descarga: "exportacion-fiscal-2026-4T.zip" si es un trimestre
     * terminado; con las fechas si es otro rango o el trimestre está a medias
     * (para no confundirlo después con el completo).
     */
    public static function fileName(Carbon $from, Carbon $to): string
    {
        $quarter = FiscalQuarter::fromRange($from, $to);
        $period = $quarter !== null && ! $quarter->isCurrent() && ! $quarter->isFuture()
            ? $quarter->slug()
            : $from->toDateString().'_'.$to->toDateString();

        return "exportacion-fiscal-{$period}.zip";
    }

    private function ticketRows(Collection $tickets, bool $rectifying = false, bool $invoice = false): array
    {
        $full = $invoice || $rectifying;
        $rows = [array_merge(
            ['Número completo', 'Serie', 'Año', 'Número', 'Fecha', 'Hora', 'Estado', 'Tipo de pedido', 'Atendió', 'Base imponible', 'Cuota IVA', 'Total', 'Formas de pago', 'NIF emisor'],
            $full ? ['Tipo de documento', 'Tipo VERI*FACTU', 'Fecha de la operación', 'NIF destinatario', 'Destinatario', 'Domicilio destinatario', 'País'] : ['Canjeado por'],
            $invoice ? ['Sustituye a (canje)'] : [],
            $rectifying ? ['Rectifica a', 'Método', 'Motivo', 'Código de motivo'] : [],
        )];
        foreach ($tickets as $t) {
            $rows[] = array_merge([
                $t->fullNumber(), $t->series_code, $t->year, $t->number, $t->issued_at->format('d/m/Y'), $t->issued_at->format('H:i:s'),
                $t->status->label(), $t->order_type?->label() ?? '', $t->issuedBy?->name ?? '',
                $this->amount($t->tax_base), $this->amount($t->tax_amount), $this->amount($t->total),
                $t->payments->map(fn ($p) => $p->method->label().' '.$this->amount($p->amount))->implode(' + '),
                $t->issuer['tax_id'] ?? '',
            ],
                $full ? [
                    $t->type->label(), $t->verifactuType(), $t->operation_date?->format('d/m/Y') ?? '',
                    $t->recipient['tax_id'] ?? '', $t->recipient['name'] ?? '',
                    trim(($t->recipient['address'] ?? '').' · '.($t->recipient['postal_code'] ?? '').' '.($t->recipient['city'] ?? ''), ' ·'),
                    $t->recipient['country'] ?? '',
                ] : [$t->exchangedBy?->fullNumber() ?? ''],
                $invoice ? [$t->replacedTicket?->fullNumber() ?? ''] : [],
                $rectifying ? [$t->rectifiedTicket?->fullNumber() ?? '', $t->rectification_method?->label() ?? '', $t->rectification_reason ?? '', $t->rectification_reason_code ?? ''] : [],
            );
        }

        return $rows;
    }

    private function lineRows(Collection $tickets): array
    {
        $rows = [['Número completo', 'Serie', 'Año', 'Número', 'Línea', 'Línea padre', 'Cantidad', 'Producto', 'Variante', 'Tipo IVA', 'Importe', 'Descuento', 'Invitación', 'Importe tributable']];
        foreach ($tickets as $t) {
            foreach ($t->lines as $l) {
                $rows[] = [
                    $t->fullNumber(), $t->series_code, $t->year, $t->number, $l->id, $l->parent_line_id ?? '', $l->quantity, $l->name, $l->variant_name ?? '',
                    Format::percentInput($l->vat_rate), $this->amount($l->line_total), $this->amount($l->discount_amount + $l->order_discount_amount),
                    $l->is_invitation ? 'Sí' : 'No', $this->amount($l->taxable_amount),
                ];
            }
        }

        return $rows;
    }

    private function vatRows(Collection $tickets): array
    {
        $rows = [['Número completo', 'Serie', 'Año', 'Número', 'Fecha', 'Tipo IVA (%)', 'Base imponible', 'Cuota', 'Total']];
        foreach ($tickets as $t) {
            foreach ($t->vat_breakdown as $v) {
                $rows[] = [$t->fullNumber(), $t->series_code, $t->year, $t->number, $t->issued_at->format('d/m/Y'), Format::percentInput($v['rate']), $this->amount($v['base']), $this->amount($v['tax']), $this->amount($v['total'])];
            }
        }

        return $rows;
    }

    private function closureRows(Collection $closures): array
    {
        $rows = [['Z nº', 'Apertura', 'Cierre', 'Abrió', 'Cerró', 'Fondo inicial', 'Efectivo esperado', 'Contado', 'Diferencia', 'Tickets', 'Facturas', 'Rectificativos', 'Canjes (no suman)', 'Total ventas', 'Propinas']];
        foreach ($closures as $c) {
            $r = $c->z_report ?? [];
            $rows[] = [
                $c->z_full_number, $c->opened_at->format('d/m/Y H:i'), $c->closed_at?->format('d/m/Y H:i') ?? '',
                $c->openedBy?->name ?? '', $c->closedBy?->name ?? '',
                $this->amount($c->opening_float), $this->amount($c->expected_cash), $this->amount($c->counted_cash), $this->amount($c->difference),
                $r['tickets']['count'] ?? '', $r['invoices']['count'] ?? 0, $r['rectifications']['count'] ?? '', $r['exchanges']['count'] ?? 0,
                $this->amount($r['sales_total'] ?? null), $this->amount($r['tips']['total'] ?? null),
            ];
        }

        return $rows;
    }

    /** @return list<array{rate: int, base: int, tax: int, total: int}> */
    public function vatTotals(Collection $tickets): array
    {
        $totals = [];
        foreach ($tickets as $t) {
            foreach ($t->vat_breakdown as $v) {
                $totals[$v['rate']] ??= ['rate' => $v['rate'], 'base' => 0, 'tax' => 0, 'total' => 0];
                foreach (['base', 'tax', 'total'] as $k) {
                    $totals[$v['rate']][$k] += $v[$k];
                }
            }
        }
        ksort($totals);

        return array_values($totals);
    }

    /** CSV para Excel en español: separador ";", UTF-8 con BOM. */
    private function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        fwrite($out, "\u{FEFF}");
        foreach ($rows as $row) {
            fputcsv($out, $row, ';', '"', '');
        }
        rewind($out);

        return stream_get_contents($out);
    }

    /** 1250 → "12,50" (sin símbolo, para hojas de cálculo). */
    private function amount(?int $cents): string
    {
        return $cents === null ? '' : Format::moneyInput($cents);
    }

    private function recordRows(Collection $records): array
    {
        $rows = [['registro', 'operacion', 'nif_emisor', 'num_serie', 'fecha_expedicion', 'tipo_factura', 'cuota_total', 'importe_total',
            'subsanacion', 'generado', 'huella_anterior', 'huella', 'estado', 'codigo_error', 'error', 'csv_envio', 'estado_consulta_aeat']];
        foreach ($records as $r) {
            $rows[] = [
                $r->id, $r->isAlta() ? 'Alta' : 'Anulación', $r->issuer_nif, $r->invoice_number, $r->issue_date, $r->invoice_type ?? '',
                $this->amount($r->tax_total), $this->amount($r->amount_total), $r->is_correction ? 'S' : 'N', $r->generated_at,
                $r->previous_hash ?? '', $r->hash, $r->state?->status ?? '', $r->state?->error_code ?? '', $r->state?->error_message ?? '',
                $r->state?->submission?->csv ?? '', $r->state?->aeat_status ?? '',
            ];
        }

        return $rows;
    }

    /** Contenido íntegro de cada registro (el mismo XML que se envía a la AEAT). */
    private function recordsXml(Collection $records): string
    {
        $doc = new DOMDocument('1.0', 'UTF-8');
        $doc->formatOutput = true;
        $root = $doc->appendChild($doc->createElement('RegistrosFacturacion'));
        foreach ($records as $record) {
            $fragment = new DOMDocument;
            $fragment->loadXML($record->xml);
            $root->appendChild($doc->importNode($fragment->documentElement, true));
        }

        return (string) $doc->saveXML();
    }

    private function readme(Carbon $from, Carbon $to, int $tickets, int $rectifying, int $closures, int $invoices = 0, int $records = 0): string
    {
        $s = Setting::current();

        return "Exportación de datos fiscales\n{$s->legal_name} · NIF {$s->tax_id}\n"
            .'Periodo: '.$from->format('d/m/Y').' – '.$to->format('d/m/Y')."\nGenerado: ".now()->format('d/m/Y H:i')."\n\n"
            ."tickets.csv / tickets.pdf   Facturas simplificadas ({$tickets})\n"
            ."facturas.csv                Facturas completas: directas (F1) y canjes de tickets (F3) ({$invoices})\n"
            ."rectificativos.csv          Rectificativas de tickets (R) y de facturas (FR) ({$rectifying})\n"
            ."lineas.csv                  Líneas de todos los tickets\n"
            ."desglose_iva.csv            Desglose de IVA por ticket y tipo\n"
            ."cierres_z.csv / .pdf        Cierres de caja Z ({$closures})\n"
            .($records ? "registros_verifactu.csv/.xml  Registros de facturación VERI*FACTU ({$records}): huella encadenada,\n"
                ."                            estado en la AEAT y XML íntegro de cada registro\n" : '')
            ."\n"
            ."Importes en euros con coma decimal, IVA incluido salvo base y cuota. CSV separado por punto y coma.\n"
            ."Los canjes (factura que sustituye a un ticket, art. 15.6 RD 1619/2012) no suman en el resumen de IVA:\n"
            ."su ticket ya está incluido; en tickets.csv figura como canjeado con la factura que lo sustituye.\n"
            ."Numeración: correlativa dentro de cada serie y año natural, SERIE-AA-NÚMERO (T-26-000001, Z-26-0001);\n"
            ."vuelve a 1 el 1 de enero (hora peninsular). La clave de cada documento es serie + año + número.\n"
            .$this->missingNumbers($from, $to);
    }

    /** Números emitidos que no están en el sistema porque se restauró una copia anterior (NumberingRecovery). */
    private function missingNumbers(Carbon $from, Carbon $to): string
    {
        $lines = AuditLog::query()->where('action', NumberingRecovery::AUDIT)->orderBy('id')->get()
            ->filter(fn (AuditLog $log) => $log->new_values['anio'] >= $from->year && $log->new_values['anio'] <= $to->year)
            ->map(fn (AuditLog $log) => sprintf("  %s-%02d: del %d al %d (copia restaurada el %s)\n", $log->new_values['serie'], $log->new_values['anio'] % 100,
                $log->old_values['ultimo'] + 1, $log->new_values['ultimo'], $log->created_at->format('d/m/Y')));

        return $lines->isEmpty() ? '' : "\nNúmeros que NO están en el sistema: se emitieron después de una copia de seguridad que hubo que\n"
            ."restaurar, y no se han vuelto a usar. Consérvese el papel o el PDF de esos documentos.\n".$lines->implode('');
    }
}
