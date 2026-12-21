<?php

namespace App\Services\AccountingSync\Connectors;

use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * TallyPrime / Tally.ERP 9 over Tally's XML interface (Tally acting as a server,
 * usually port 9000). Tally normally runs on a computer in the office, which this
 * website can only reach if that address is open to it. When it is not, the
 * same journals can be downloaded as an XML file and imported in Tally
 * (Import > Vouchers), see self::envelope().
 *
 * Outside accounts here are Tally ledgers, identified by their exact name.
 */
class TallyConnector extends Connector
{
    protected function send(string $xml): string
    {
        $host = (string) $this->integration->host;
        if ($host === '') {
            throw new AccountingSyncException('Enter the Tally server address first, for example http://192.168.1.20:9000.');
        }

        try {
            $response = Http::withBody($xml, 'text/xml; charset=utf-8')->timeout(20)->post($host);
        } catch (Throwable $e) {
            throw new AccountingSyncException('Could not reach Tally at '.$host.'. Check that Tally is open, acting as a server on that port, and reachable from this website. Or use the file download instead.');
        }

        if ($response->failed()) {
            throw new AccountingSyncException('Tally answered with HTTP '.$response->status().'.');
        }

        $body = $response->body();
        // Older Tally versions answer in UTF-16.
        if (str_starts_with($body, "\xFF\xFE") || str_starts_with($body, "\xFE\xFF")) {
            $body = mb_convert_encoding($body, 'UTF-8', 'UTF-16');
        }

        return $body;
    }

    protected function companyXml(): string
    {
        $company = trim((string) $this->integration->company_name);

        return $company === '' ? '' : '<SVCURRENTCOMPANY>'.self::xml($company).'</SVCURRENTCOMPANY>';
    }

    public function testConnection(): string
    {
        $count = count($this->fetchAccounts());

        return ($this->integration->company_name ?: 'Open Tally company').' ('.$count.' ledgers)';
    }

    public function fetchAccounts(): array
    {
        $xml = '<ENVELOPE><HEADER><VERSION>1</VERSION><TALLYREQUEST>Export</TALLYREQUEST><TYPE>Collection</TYPE><ID>NSalesLedgers</ID></HEADER>'
            .'<BODY><DESC><STATICVARIABLES><SVEXPORTFORMAT>$$SysName:XML</SVEXPORTFORMAT>'.$this->companyXml().'</STATICVARIABLES>'
            .'<TDL><TDLMESSAGE><COLLECTION NAME="NSalesLedgers" ISMODIFY="No"><TYPE>Ledger</TYPE><FETCH>Name, Parent</FETCH></COLLECTION></TDLMESSAGE></TDL>'
            .'</DESC></BODY></ENVELOPE>';

        $body = $this->send($xml);

        if (preg_match('/<LINEERROR>(.*?)<\/LINEERROR>/s', $body, $error)) {
            throw new AccountingSyncException('Tally: '.self::text($error[1]));
        }

        preg_match_all('/<LEDGER\b[^>]*\bNAME="([^"]*)"[^>]*>(.*?)<\/LEDGER>/s', $body, $matches, PREG_SET_ORDER);

        return collect($matches)->map(function (array $match) {
            preg_match('/<PARENT[^>]*>(.*?)<\/PARENT>/s', $match[2], $parent);
            $name = self::text($match[1]);

            return ['id' => $name, 'name' => $name, 'code' => '', 'type' => self::text($parent[1] ?? '')];
        })->unique('id')->sortBy('name')->values()->all();
    }

    public function pushJournal(array $journal): string
    {
        $body = $this->send(self::envelope([$journal], (string) $this->integration->company_name));

        preg_match('/<CREATED>\s*(\d+)\s*<\/CREATED>/', $body, $created);
        preg_match('/<ERRORS>\s*(\d+)\s*<\/ERRORS>/', $body, $errors);

        if ((int) ($created[1] ?? 0) < 1 || (int) ($errors[1] ?? 0) > 0) {
            preg_match_all('/<LINEERROR>(.*?)<\/LINEERROR>/s', $body, $lineErrors);
            $reason = collect($lineErrors[1] ?? [])->map(fn ($e) => self::text($e))->implode(' ');

            throw new AccountingSyncException('Tally did not create the voucher'.($reason !== '' ? ': '.$reason : '. Check that every mapped ledger exists in the company.'));
        }

        preg_match('/<LASTVCHID>\s*(\d+)\s*<\/LASTVCHID>/', $body, $id);

        return (string) ($id[1] ?? $journal['number']);
    }

    /** A Tally import file holding one Journal voucher per journal. */
    public static function envelope(array $journals, string $company = ''): string
    {
        $company = trim($company);
        $vouchers = implode('', array_map([self::class, 'voucher'], $journals));

        return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
            .'<ENVELOPE><HEADER><TALLYREQUEST>Import Data</TALLYREQUEST></HEADER><BODY><IMPORTDATA>'
            .'<REQUESTDESC><REPORTNAME>Vouchers</REPORTNAME>'
            .($company !== '' ? '<STATICVARIABLES><SVCURRENTCOMPANY>'.self::xml($company).'</SVCURRENTCOMPANY></STATICVARIABLES>' : '')
            .'</REQUESTDESC><REQUESTDATA>'.$vouchers.'</REQUESTDATA></IMPORTDATA></BODY></ENVELOPE>';
    }

    protected static function voucher(array $journal): string
    {
        $entries = '';
        foreach ($journal['lines'] as $line) {
            $isDebit = $line['debit'] > 0;
            $amount = self::amount($isDebit ? $line['debit'] : $line['credit']);
            // Tally: a debit is "deemed positive" with a negative amount.
            $entries .= '<ALLLEDGERENTRIES.LIST>'
                .'<LEDGERNAME>'.self::xml($line['account_id']).'</LEDGERNAME>'
                .'<ISDEEMEDPOSITIVE>'.($isDebit ? 'Yes' : 'No').'</ISDEEMEDPOSITIVE>'
                .'<AMOUNT>'.($isDebit ? '-' : '').$amount.'</AMOUNT>'
                .'</ALLLEDGERENTRIES.LIST>';
        }

        $narration = trim($journal['memo'].($journal['reference'] ? ' Ref: '.$journal['reference'] : ''));

        return '<TALLYMESSAGE xmlns:UDF="TallyUDF"><VOUCHER VCHTYPE="Journal" ACTION="Create">'
            .'<DATE>'.str_replace('-', '', $journal['date']).'</DATE>'
            .'<VOUCHERTYPENAME>Journal</VOUCHERTYPENAME>'
            .'<VOUCHERNUMBER>'.self::xml($journal['number']).'</VOUCHERNUMBER>'
            .'<REFERENCE>'.self::xml((string) $journal['reference']).'</REFERENCE>'
            .'<NARRATION>'.self::xml($narration).'</NARRATION>'
            .$entries
            .'</VOUCHER></TALLYMESSAGE>';
    }

    protected static function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected static function text(string $value): string
    {
        return trim(html_entity_decode($value, ENT_XML1 | ENT_QUOTES, 'UTF-8'));
    }
}
