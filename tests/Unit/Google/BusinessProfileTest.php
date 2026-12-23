<?php

// SPDX-License-Identifier: AGPL-3.0-or-later

declare(strict_types=1);

namespace WpReviews\Tests\Unit\Google;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use WpReviews\Copy;
use WpReviews\Google\BusinessProfile;
use WpReviews\Review;
use WpReviews\SourceException;

final class BusinessProfileTest extends TestCase
{
    private const BASE = 'token https://businessprofilereviews.googleapis.com/v1alpha/locations/1/';

    public function testReadsEveryPageAndGooglesOwnSummary(): void
    {
        $transport = new FakeTransport([
            self::ok(['averageRating' => 4.3, 'reviewCount' => 3]),
            self::ok(['reviews' => [self::review('a'), self::review('b')], 'nextPageToken' => 'more&more']),
            self::ok(['reviews' => [self::review('b'), self::review('c')]]),
        ]);
        $now = new \DateTimeImmutable('2026-12-23T12:00:00Z');

        $copy = (new BusinessProfile($transport, 'token'))->fetch('locations/1', $now);

        self::assertSame(4.3, $copy->rating->average);
        self::assertSame(3, $copy->rating->count);
        self::assertSame($now, $copy->fetchedAt);
        self::assertSame(
            ['locations/1/reviews/a', 'locations/1/reviews/b', 'locations/1/reviews/c'],
            array_map(static fn(Review $r): string => $r->id, $copy->reviews),
        );
        self::assertSame([
            self::BASE . 'reviewSummary',
            self::BASE . 'reviews?pageSize=50',
            self::BASE . 'reviews?pageSize=50&pageToken=more%26more',
        ], $transport->asked);
    }

    public function testKeepsAReviewAsItWasWritten(): void
    {
        $review = $this->fetch(self::review('a', [
            'comment' => " <b>Great</b>\ncoffee ☕ ",
            'reviewReply' => ['comment' => 'Thank you!', 'reviewReplyState' => 'APPROVED'],
        ]))->reviews[0];

        self::assertSame('Sam Example', $review->author);
        self::assertSame('https://example.com/sam.png', $review->photoUrl);
        self::assertSame(4, $review->rating);
        self::assertSame(" <b>Great</b>\ncoffee ☕ ", $review->comment);
        self::assertSame('Thank you!', $review->reply);
        self::assertSame('2026-11-02T08:30:00.123456', $review->createdAt->format('Y-m-d\TH:i:s.u'));
    }

    #[DataProvider('unpublishedReplies')]
    public function testLeavesOutAReplyThatIsNotPublic(string $state): void
    {
        $reply = ['comment' => 'Not public', 'reviewReplyState' => $state];

        self::assertSame('', $this->fetch(self::review('a', ['reviewReply' => $reply]))->reviews[0]->reply);
    }

    /** @return iterable<string, array{string}> */
    public static function unpublishedReplies(): iterable
    {
        yield 'still being checked' => ['PENDING'];
        yield 'refused' => ['REJECTED'];
        yield 'unknown' => ['STATE_UNSPECIFIED'];
    }

    public function testALocationWithoutReviewsIsNotAnError(): void
    {
        $copy = (new BusinessProfile(new FakeTransport([self::ok([]), self::ok([])]), 'token'))
            ->fetch('locations/1', new \DateTimeImmutable());

        self::assertSame([], $copy->reviews);
        self::assertSame(0, $copy->rating->count);
    }

    #[DataProvider('failures')]
    public function testSaysWhatWentWrong(int $status, string $body, string $message): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage($message);

        (new BusinessProfile(new FakeTransport([['status' => $status, 'body' => $body]]), 'token'))
            ->fetch('locations/1', new \DateTimeImmutable());
    }

    /** @return iterable<string, array{int, string, string}> */
    public static function failures(): iterable
    {
        yield 'signed out' => [401, '', 'Connect the account again'];
        yield 'not approved or not a manager' => [403, '', 'needs approval'];
        yield 'unknown location' => [404, '', 'no such location'];
        yield 'over the limit' => [429, '', 'request limit'];
        yield 'anything else' => [503, '', 'status 503'];
        yield 'not JSON' => [200, '<html>', 'not JSON'];
        yield 'not an object' => [200, '"text"', 'not an object'];
        yield 'a wrong type' => [200, '{"reviewCount":"3"}', 'reviewCount'];
        yield 'an impossible rating' => [200, '{"averageRating":6}', 'Not a rating'];
        yield 'a wrong number' => [200, '{"averageRating":"4"}', 'averageRating'];
    }

    /** @param array<string, mixed> $changes */
    #[DataProvider('unreadableReviews')]
    public function testRefusesAReviewItCannotRead(array $changes, string $message): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage($message);

        $this->fetch(self::review('a', $changes));
    }

    /** @return iterable<string, array{array<string, mixed>, string}> */
    public static function unreadableReviews(): iterable
    {
        yield 'no stars' => [['starRating' => 0], '1 to 5 stars'];
        yield 'six stars' => [['starRating' => 6], '1 to 5 stars'];
        yield 'no id' => [['name' => ''], 'needs an id'];
        yield 'no date' => [['createTime' => ''], 'createTime'];
        yield 'an impossible date' => [['createTime' => '2026-99-99T00:00:00Z'], 'createTime'];
        yield 'text for a reviewer' => [['reviewer' => 'Sam'], 'reviewer'];
        yield 'a number for a comment' => [['comment' => 5], 'comment'];
    }

    public function testRefusesAListOfSomethingElse(): void
    {
        $this->expectException(SourceException::class);

        (new BusinessProfile(new FakeTransport([self::ok([]), self::ok(['reviews' => ['text']])]), 'token'))
            ->fetch('locations/1', new \DateTimeImmutable());
    }

    #[DataProvider('notLocations')]
    public function testAsksNothingForSomethingThatIsNotALocation(string $location): void
    {
        $transport = new FakeTransport([]);
        try {
            (new BusinessProfile($transport, 'token'))->fetch($location, new \DateTimeImmutable());
            self::fail('It was accepted.');
        } catch (SourceException) {
            self::assertSame([], $transport->asked);
        }
    }

    /** @return iterable<array{string}> */
    public static function notLocations(): iterable
    {
        yield [''];
        yield ['1'];
        yield ['locations/'];
        yield ['locations/1/reviews'];
        yield ['locations/1?x=y'];
        yield ["locations/1\n"];
    }

    public function testStopsWhenThePagesNeverEnd(): void
    {
        $this->expectException(SourceException::class);
        $this->expectExceptionMessage('more pages');

        $endless = array_fill(0, 200, self::ok(['nextPageToken' => 'again']));
        (new BusinessProfile(new FakeTransport([self::ok([]), ...$endless]), 'token'))
            ->fetch('locations/1', new \DateTimeImmutable());
    }

    /** @param array<string, mixed> $review */
    private function fetch(array $review): Copy
    {
        return (new BusinessProfile(new FakeTransport([self::ok([]), self::ok(['reviews' => [$review]])]), 'token'))
            ->fetch('locations/1', new \DateTimeImmutable());
    }

    /**
     * @param array<string, mixed> $changes
     * @return array<string, mixed>
     */
    private static function review(string $id, array $changes = []): array
    {
        return $changes + [
            'name' => "locations/1/reviews/{$id}",
            'reviewer' => ['displayName' => 'Sam Example', 'profilePhotoUri' => 'https://example.com/sam.png'],
            'starRating' => 4,
            'comment' => 'Good coffee',
            'createTime' => '2026-11-02T08:30:00.123456789Z',
        ];
    }

    /**
     * @param array<string, mixed> $body
     * @return array{status: int, body: string}
     */
    private static function ok(array $body): array
    {
        return ['status' => 200, 'body' => json_encode((object) $body, JSON_THROW_ON_ERROR)];
    }
}
