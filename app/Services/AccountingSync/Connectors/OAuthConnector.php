<?php

namespace App\Services\AccountingSync\Connectors;

use App\Services\AccountingSync\AccountingSyncException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/** Shared token handling for the products that sign in with OAuth 2.0. */
abstract class OAuthConnector extends Connector
{
    abstract protected function tokenUrl(): string;

    /** Some token endpoints want the client ID and secret as HTTP Basic auth instead of form fields. */
    protected function sendsClientCredentialsAsBasicAuth(): bool
    {
        return false;
    }

    /** Sends a token request (code exchange or refresh) and returns the decoded body. */
    protected function requestToken(array $params): array
    {
        $request = Http::asForm()->acceptJson()->timeout(30);

        if ($this->sendsClientCredentialsAsBasicAuth()) {
            $request = $request->withBasicAuth((string) $this->integration->client_id, (string) $this->integration->client_secret);
        } else {
            $params += [
                'client_id' => $this->integration->client_id,
                'client_secret' => $this->integration->client_secret,
            ];
        }

        $response = $request->post($this->tokenUrl(), $params);

        $body = $response->json() ?? [];
        if ($response->failed() || isset($body['error']) || empty($body['access_token'])) {
            $reason = $body['error_description'] ?? $body['error'] ?? ('HTTP '.$response->status());
            throw new AccountingSyncException($this->integration->label().' refused the sign-in: '.$reason.'. Check the client ID and secret, then connect again.');
        }

        return $body;
    }

    protected function saveTokens(array $body): void
    {
        $this->integration->access_token = $body['access_token'];
        if (! empty($body['refresh_token'])) {
            $this->integration->refresh_token = $body['refresh_token'];
        }
        $this->integration->token_expires_at = now()->addSeconds((int) ($body['expires_in'] ?? 3600));
        $this->integration->save();
    }

    protected function exchangeCode(string $code, string $redirectUri): void
    {
        $this->saveTokens($this->requestToken([
            'grant_type' => 'authorization_code',
            'code' => $code,
            'redirect_uri' => $redirectUri,
        ]));
    }

    /** A current access token, refreshed when it has expired or is about to. */
    protected function accessToken(): string
    {
        $integration = $this->integration;

        if (blank($integration->refresh_token)) {
            throw new AccountingSyncException($integration->label().' is not connected. Open its settings and choose Connect.');
        }

        if (blank($integration->access_token) || ! $integration->token_expires_at || $integration->token_expires_at->lte(now()->addMinute())) {
            try {
                $this->saveTokens($this->requestToken([
                    'grant_type' => 'refresh_token',
                    'refresh_token' => $integration->refresh_token,
                ]));
            } catch (AccountingSyncException $e) {
                throw new AccountingSyncException($integration->label().' sign-in has expired or was revoked. Open its settings and choose Connect again.');
            }
        }

        return (string) $integration->access_token;
    }

    abstract protected function api(): PendingRequest;

    /** Turns an error response into a message the admin can act on. */
    abstract protected function errorMessage(Response $response): string;

    protected function check(Response $response): array
    {
        if ($response->failed()) {
            throw new AccountingSyncException($this->errorMessage($response));
        }

        return $response->json() ?? [];
    }
}
