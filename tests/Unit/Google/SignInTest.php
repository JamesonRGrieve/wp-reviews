<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit\Google;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpReviews\Google\SignIn;
use WpReviews\SourceException;

final class SignInTest extends TestCase
{
    private const BACK = 'https://example.com/wp-admin/admin-post.php?action=wp_reviews_connected';

    public function testAsksForLastingAccessToTheBusinessProfileOnly(): void
    {
        $url = (new SignIn(new FakeTransport([]), 'id', 'secret'))->consentUrl(self::BACK, 'nonce');

        self::assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        self::assertStringNotContainsString('secret', $url);
        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        self::assertSame([
            'client_id' => 'id',
            'redirect_uri' => self::BACK,
            'response_type' => 'code',
            'scope' => 'https://www.googleapis.com/auth/business.manage',
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => 'nonce',
        ], $query);
    }

    public function testExchangesTheCodeAndThenTheRefreshToken(): void
    {
        $transport = new FakeTransport([
            ['status' => 200, 'body' => '{"access_token":"a1","refresh_token":"r1"}'],
            ['status' => 200, 'body' => '{"access_token":"a2"}'],
        ]);
        $signIn = new SignIn($transport, 'id', 'secret');

        self::assertSame('r1', $signIn->refreshToken('code', self::BACK));
        self::assertSame('a2', $signIn->accessToken('r1'));
        self::assertSame([
            'https://oauth2.googleapis.com/token grant_type=authorization_code&code=code&redirect_uri=' . urlencode(self::BACK) . '&client_id=id&client_secret=secret',
            'https://oauth2.googleapis.com/token grant_type=refresh_token&refresh_token=r1&client_id=id&client_secret=secret',
        ], $transport->asked);
    }

    #[DataProvider('failures')]
    public function testSaysWhatWentWrong(int $status, string $body, string $message): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage($message);

        (new SignIn(new FakeTransport([['status' => $status, 'body' => $body]]), 'id', 'secret'))->accessToken('r1');
    }

    /** @return iterable<string, array{int, string, string}> */
    public static function failures(): iterable
    {
        yield 'withdrawn' => [400, '{"error":"invalid_grant"}', 'connect the account again'];
        yield 'wrong secret' => [401, '{"error":"invalid_client"}', 'client ID and secret'];
        yield 'Google is down' => [500, '', 'status 500'];
        yield 'no token' => [200, '{}', 'no token'];
    }

    public function testATokenThatIsAlreadyGoneCountsAsWithdrawn(): void
    {
        $transport = new FakeTransport([['status' => 200, 'body' => ''], ['status' => 400, 'body' => '']]);
        $signIn = new SignIn($transport, 'id', 'secret');
        $signIn->withdraw('r1');
        $signIn->withdraw('r1');

        self::assertCount(2, $transport->asked);
    }

    public function testSaysWhenAccessWasNotWithdrawn(): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage('not withdrawn');

        (new SignIn(new FakeTransport([['status' => 503, 'body' => '']]), 'id', 'secret'))->withdraw('r1');
    }
}
