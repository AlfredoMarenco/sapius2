<?php

namespace App\Services\Invoicing;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class FacturapiService
{
    public function isConfigured(): bool
    {
        return trim((string) config('invoicing.facturapi.api_key', '')) !== '';
    }

    public function isLiveMode(): bool
    {
        $key = trim((string) config('invoicing.facturapi.api_key', ''));

        return str_starts_with($key, 'sk_live_');
    }

    public function getBaseUrl(): string
    {
        return rtrim((string) config('invoicing.facturapi.base_url', 'https://www.facturapi.io/v2'), '/');
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function createInvoice(array $payload): array
    {
        $this->ensureConfigured();

        $response = $this->client()->post($this->getBaseUrl().'/invoices', $payload);

        if (! $response->successful()) {
            throw new RuntimeException($this->translateError($response, 'No se pudo timbrar la factura ante el SAT'));
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    public function downloadPdf(string $facturapiInvoiceId): string
    {
        $this->ensureConfigured();

        $response = $this->client(false)->get($this->getBaseUrl()."/invoices/{$facturapiInvoiceId}/pdf");

        if (! $response->successful()) {
            throw new RuntimeException($this->translateError($response, 'No se pudo descargar el PDF de la factura'));
        }

        return $response->body();
    }

    public function downloadXml(string $facturapiInvoiceId): string
    {
        $this->ensureConfigured();

        $response = $this->client(false)->get($this->getBaseUrl()."/invoices/{$facturapiInvoiceId}/xml");

        if (! $response->successful()) {
            throw new RuntimeException($this->translateError($response, 'No se pudo descargar el XML de la factura'));
        }

        return $response->body();
    }

    public function sendByEmail(string $facturapiInvoiceId, ?string $email = null): void
    {
        $this->ensureConfigured();

        $body = $email ? ['email' => $email] : [];
        $response = $this->client()->post($this->getBaseUrl()."/invoices/{$facturapiInvoiceId}/email", $body);

        if (! $response->successful()) {
            throw new RuntimeException($this->translateError($response, 'No se pudo enviar la factura por correo'));
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function cancelInvoice(string $facturapiInvoiceId, string $motive, ?string $substitution = null): array
    {
        $this->ensureConfigured();

        $query = ['motive' => $motive];
        if ($motive === '01' && $substitution) {
            $query['substitution'] = $substitution;
        }

        $url = $this->getBaseUrl()."/invoices/{$facturapiInvoiceId}?".http_build_query($query);
        $response = $this->client()->delete($url);

        if (! $response->successful()) {
            throw new RuntimeException($this->translateError($response, 'No se pudo cancelar la factura ante el SAT'));
        }

        $json = $response->json();

        return is_array($json) ? $json : [];
    }

    protected function client(bool $json = true): PendingRequest
    {
        $apiKey = trim((string) config('invoicing.facturapi.api_key', ''));
        $timeout = (int) config('invoicing.facturapi.timeout', 25);

        $request = Http::withToken($apiKey)->timeout($timeout);

        return $json ? $request->acceptJson()->asJson() : $request;
    }

    protected function ensureConfigured(): void
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('La facturación electrónica aún no está configurada (falta FACTURAPI_API_KEY).');
        }
    }

    protected function translateError(Response $response, string $fallbackPrefix): string
    {
        $body = $response->json();
        $message = is_array($body) ? (string) ($body['message'] ?? '') : '';

        if ($message === '') {
            return "{$fallbackPrefix} (HTTP {$response->status()}).";
        }

        $lower = mb_strtolower($message, 'UTF-8');

        if (str_contains($lower, 'legal_name') || str_contains($lower, 'nombre o razón social')) {
            return 'El Nombre o Razón Social no coincide con el registrado ante el SAT para ese RFC. Verifica tu Constancia de Situación Fiscal.';
        }
        if (str_contains($lower, 'zip') || str_contains($lower, 'código postal')) {
            return 'El Código Postal fiscal no coincide con el registrado ante el SAT para ese RFC.';
        }
        if (str_contains($lower, 'tax_system') || str_contains($lower, 'régimen')) {
            return 'El Régimen Fiscal no coincide con el registrado ante el SAT para ese RFC.';
        }
        if (str_contains($lower, 'use') || str_contains($lower, 'uso de cfdi')) {
            return 'El Uso de CFDI seleccionado no es compatible con el Régimen Fiscal del receptor.';
        }

        return "{$fallbackPrefix}: {$message}";
    }
}
