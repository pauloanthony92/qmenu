<?php

namespace App\Invoicing;

use App\Models\Restaurant;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * InvoiceXpress (API v2): cria a fatura-recibo e finaliza-a.
 * Documentação: https://invoicexpress.com/api-v2 — POST /invoice_receipts.json e
 * PUT /invoice_receipts/{id}/change-state.json com state=finalized.
 *
 * A VALIDAR numa conta de testes antes de produção: nomes das taxas de IVA da conta
 * (IVA6/IVA13/IVA23), arredondamento dos preços sem IVA e o campo do ATCUD na resposta.
 */
class InvoiceXpressProvider implements InvoicingProvider
{
    public function issueInvoiceReceipt(Restaurant $restaurant, array $document): array
    {
        if (! $restaurant->invoicing_account || ! $restaurant->invoicing_api_key) {
            throw new RuntimeException('A ligação ao InvoiceXpress não está configurada.');
        }

        return $this->issue($restaurant->invoicing_account, $restaurant->invoicing_api_key, $document);
    }

    /**
     * Emite numa conta qualquer (a do restaurante, ou a da própria QMenu para as mensalidades).
     * $document['client'] (opcional) substitui o cliente montado a partir do NIF e do email.
     */
    /**
     * @param  callable(string): void|null  $created  chamado logo depois de criar o documento (para guardar o id)
     * @param  string|null  $existingId  documento já criado numa tentativa anterior: continua esse, não cria outro
     */
    public function issue(string $account, string $apiKey, array $document, ?callable $created = null, ?string $existingId = null): array
    {
        if ($account === '' || $apiKey === '') {
            throw new RuntimeException('A ligação ao InvoiceXpress não está configurada.');
        }
        $http = fn () => Http::baseUrl("https://{$account}.app.invoicexpress.com")
            ->withQueryParameters(['api_key' => $apiKey])
            ->acceptJson()
            ->asJson()
            ->timeout(15);

        $client = ['name' => 'Consumidor final', 'code' => $document['nif'] ?: 'consumidor-final'];
        if ($document['nif']) {
            $client['fiscal_id'] = $document['nif'];
            $client['name'] = 'Cliente '.$document['nif'];
        }
        if ($document['email']) {
            $client['email'] = $document['email'];
        }
        $client = array_filter($document['client'] ?? $client, fn ($v) => $v !== null && $v !== '');

        $id = $existingId;
        if ($id === null) {
            $doc = $http()->post('/invoice_receipts.json', [
                'invoice_receipt' => [
                    'date' => $document['date'],
                    'due_date' => $document['date'],
                    'reference' => $document['reference'],
                    'client' => $client,
                    'items' => array_map(fn ($line) => [
                        'name' => mb_substr($line['name'], 0, 100),
                        'description' => $line['name'],
                        // A API recebe o preço unitário sem IVA; o IVA vem da taxa indicada.
                        'unit_price' => number_format($line['gross_cents'] / 100 / (1 + $line['vat_rate'] / 100), 6, '.', ''),
                        'quantity' => (string) $line['quantity'],
                        'tax' => ['name' => 'IVA'.$line['vat_rate']],
                    ], $document['lines']),
                ],
            ])->throw()->json('invoice_receipt');
            $id = (string) ($doc['id'] ?? throw new RuntimeException('O InvoiceXpress não devolveu o id do documento.'));
            if ($created) {
                $created($id);
            }
        }

        $finalize = $http()->put("/invoice_receipts/{$id}/change-state.json", [
            'invoice_receipt' => ['state' => 'finalized'],
        ]);
        if ($existingId === null) {
            $finalize->throw(); // a retomar, o documento pode já estar finalizado: segue para a leitura
        }

        $final = $http()->get("/invoice_receipts/{$id}.json")->throw()->json('invoice_receipt') ?? [];

        return [
            'number' => (string) ($final['inverted_sequence_number'] ?? $final['sequence_number'] ?? $id),
            'atcud' => $final['atcud'] ?? null,
            'url' => $final['permalink'] ?? null,
        ];
    }

    public function check(Restaurant $restaurant): void
    {
        $this->http($restaurant)->get('/invoice_receipts.json', ['per_page' => 1])->throw();
    }

    private function http(Restaurant $restaurant): PendingRequest
    {
        if (! $restaurant->invoicing_account || ! $restaurant->invoicing_api_key) {
            throw new RuntimeException('A ligação ao InvoiceXpress não está configurada.');
        }

        return Http::baseUrl("https://{$restaurant->invoicing_account}.app.invoicexpress.com")
            ->withQueryParameters(['api_key' => $restaurant->invoicing_api_key])
            ->acceptJson()
            ->asJson()
            ->timeout(15);
    }
}
