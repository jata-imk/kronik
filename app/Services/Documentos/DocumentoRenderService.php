<?php

namespace App\Services\Documentos;

use App\Contracts\DocumentoPdfRenderer;

final class DocumentoRenderService
{
    public function __construct(private readonly CompiladorPlantillaDocumento $compiler, private readonly DocumentoRecursoService $resources, private readonly DocumentoPdfRenderer $renderer) {}

    public function render(array $content, array $values, ?array $paquete = null): string
    {
        $sections = [];
        foreach (['contenido_html', 'encabezado_html', 'pie_html'] as $key) {
            $sections[] = $this->resources->embed($this->compiler->render($content[$key] ?? '', $values));
        }

        if ($paquete !== null) {
            $sections[0] .= view('documentos.paquete-anexo', ['snapshot' => $paquete])->render();
            $sections[1] = '<strong>Documento de prueba QA — sin validez contractual</strong>'.$sections[1];
            $content['presentacion']['marca_agua'] = 'QA — SIN VALIDEZ CONTRACTUAL';
        }

        return $this->renderer->render(...[...$sections, $content['presentacion'] ?? []]);
    }

    public function renderCotizacion(array $snapshot, string $escenarioHash): string
    {
        $plantilla = $snapshot['plantilla'] ?? null;
        $folio = e((string) ($snapshot['folio'] ?? ''));
        $fecha = e((string) ($snapshot['fecha_emision'] ?? ''));
        $huella = e(substr($escenarioHash, 0, 12));
        $empresa = $snapshot['empresa'] ?? [];
        $sucursal = $snapshot['sucursal'] ?? [];

        if (is_array($plantilla)) {
            $intro = (string) ($plantilla['contenido_embebido_html'] ?? '');
            $tplHeader = (string) ($plantilla['encabezado_embebido_html'] ?? '');
            $tplFooter = (string) ($plantilla['pie_embebido_html'] ?? '');
            $header = $tplHeader.'<div style="font-size:8pt;color:#475569;border-top:1px solid #cbd5e1;padding-top:3pt;margin-top:3pt"><strong>'.(isset($snapshot['oferta']) ? 'OFERTA VINCULANTE · PRUEBA' : 'COTIZACIÓN INFORMATIVA').'</strong> · Folio '.$folio.' · Emisión '.$fecha.'</div>';
            $body = ($intro !== '' ? '<div style="margin-bottom:10pt">'.$intro.'</div>' : '').view('documentos.cotizacion', ['snapshot' => $snapshot])->render();
            $control = '<div style="font-size:7.5pt;color:#475569;border-top:1px solid #cbd5e1;padding-top:3pt;margin-top:3pt">Folio: '.$folio.' · Emisión: '.$fecha.' · Huella: '.$huella.(! empty($snapshot['entorno_prueba']) ? ' · Entorno de prueba' : '').'</div>';
            $footer = $tplFooter.$control;
            $options = ['marca_agua' => (string) ($plantilla['presentacion']['marca_agua'] ?? '')];
        } else {
            $nombreInst = e((string) (($empresa['nombre_comercial'] ?? '') !== '' ? $empresa['nombre_comercial'] : ($empresa['razon_social'] ?? 'Institución')));
            $razon = e((string) ($empresa['razon_social'] ?? ''));
            $rfc = e((string) ($empresa['rfc'] ?? ''));
            $contacto = collect([
                ($sucursal['nombre'] ?? '') !== '' ? 'Sucursal: '.$sucursal['nombre'] : null,
                ($empresa['telefono'] ?? '') !== '' ? 'Tel.: '.$empresa['telefono'] : null,
                ($empresa['email'] ?? '') !== '' ? $empresa['email'] : null,
                ($empresa['sitio_web'] ?? '') !== '' ? $empresa['sitio_web'] : null,
            ])->filter()->map(fn ($v) => e((string) $v))->implode(' · ');

            $header = '<table style="width:100%;border-collapse:collapse;border-bottom:1.5px solid #1e3a5f;padding-bottom:4pt">'
                .'<tr>'
                .'<td style="vertical-align:top;padding:0 6pt 4pt 0">'
                .'<div style="font-size:12pt;font-weight:700;color:#0f172a">'.$nombreInst.'</div>'
                .($razon !== '' && $razon !== $nombreInst ? '<div style="font-size:8pt;color:#334155">'.$razon.'</div>' : '')
                .'<div style="font-size:7.6pt;color:#475569">'.($rfc !== '' ? 'RFC: '.$rfc.' · ' : '').$contacto.'</div>'
                .'</td>'
                .'<td style="vertical-align:top;text-align:right;white-space:nowrap;padding:0 0 4pt 6pt">'
                .'<div style="display:inline-block;background:#1e3a5f;color:#ffffff;font-size:7.5pt;font-weight:700;padding:2pt 6pt;letter-spacing:0.04em">'.(isset($snapshot['oferta']) ? 'OFERTA VINCULANTE · PRUEBA' : 'COTIZACIÓN INFORMATIVA').'</div>'
                .'<div style="font-size:9pt;font-weight:700;color:#0f172a;margin-top:2pt">'.$folio.'</div>'
                .'<div style="font-size:7.6pt;color:#475569">Emisión: '.$fecha.'</div>'
                .'</td>'
                .'</tr></table>';
            $body = view('documentos.cotizacion', ['snapshot' => $snapshot])->render();
            $footer = '<div style="font-size:7.5pt;color:#475569;border-top:1px solid #cbd5e1;padding-top:3pt">Folio: '.$folio.' · Emisión: '.$fecha.' · Huella: '.$huella.' · Documento estrictamente informativo, sin validez contractual'.(! empty($snapshot['entorno_prueba']) ? ' · Entorno de prueba' : '').'</div>';
            $options = ['marca_agua' => ''];
        }

        return $this->renderer->render($body, $header, $footer, $options);
    }
}
