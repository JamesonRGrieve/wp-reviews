<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Google;

use WpReviews\SourceException;

/** The owner's sign-in with Google (OAuth 2.0, web server flow), with the installer's own Cloud project. */
final readonly class SignIn
{
    private const CONSENT_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    private const SCOPE = 'https://www.googleapis.com/auth/business.manage';

    public function __construct(
        private Transport $transport,
        private string $clientId,
        #[\SensitiveParameter]
        private string $clientSecret,
    ) {}

    public function consentUrl(string $redirectUrl, string $state): string
    {
        return self::CONSENT_URL . '?' . http_build_query([
            'client_id' => $this->clientId,
            'redirect_uri' => $redirectUrl,
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent', // without it Google gives no refresh token to an account that signed in before
            'state' => $state,
        ]);
    }

    /** @return string the refresh token, which stays valid until the owner withdraws it */
    public function refreshToken(string $code, string $redirectUrl): string
    {
        return $this->ask('refresh_token', ['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $redirectUrl]);
    }

    /** @return string an access token, valid for about an hour */
    public function accessToken(#[\SensitiveParameter] string $refreshToken): string
    {
        return $this->ask('access_token', ['grant_type' => 'refresh_token', 'refresh_token' => $refreshToken]);
    }

    /** Google answers 400 for a token that is no longer valid, which is what was wanted. */
    public function withdraw(#[\SensitiveParameter] string $refreshToken): void
    {
        $status = $this->transport->post(self::REVOKE_URL, ['token' => $refreshToken])['status'];
        if ($status !== 200 && $status !== 400) {
            throw new SourceException("Google answered with status {$status}; the access was not withdrawn.");
        }
    }

    /** @param array<string, string> $fields */
    private function ask(string $wanted, array $fields): string
    {
        $answer = $this->transport->post(self::TOKEN_URL, $fields + ['client_id' => $this->clientId, 'client_secret' => $this->clientSecret]);
        if ($answer['status'] === 400 || $answer['status'] === 401) {
            throw new SourceException('Google refused the sign-in. Check the client ID and secret, then connect the account again.');
        }
        if ($answer['status'] !== 200) {
            throw new SourceException("Google answered the sign-in with status {$answer['status']}.");
        }
        $token = Fields::decode($answer['body'])->text($wanted);

        return $token !== '' ? $token : throw new SourceException('Google accepted the sign-in but sent no token.');
    }
}
