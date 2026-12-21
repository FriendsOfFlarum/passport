<?php

/*
 * This file is part of fof/passport.
 *
 * Copyright (c) FriendsOfFlarum.
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace FoF\Passport\Tests\unit;

use FoF\Passport\ResourceOwner;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class ResourceOwnerTest extends TestCase
{
    protected function tearDown(): void
    {
        ResourceOwner::setFields();
    }

    #[Test]
    public function it_reads_the_default_fields(): void
    {
        $owner = new ResourceOwner(['id' => 5, 'email' => 'a@example.com', 'name' => 'alice']);

        $this->assertSame('5', $owner->getId());
        $this->assertSame('a@example.com', $owner->getEmail());
        $this->assertSame('alice', $owner->getName());
    }

    #[Test]
    public function the_avatar_is_read_only_from_a_configured_field(): void
    {
        $response = ['avatar' => 'https://example.com/a.png', 'picture' => 'https://example.com/p.png'];

        $this->assertNull((new ResourceOwner($response))->getAvatarUrl());
        $this->assertSame('https://example.com/p.png', (new ResourceOwner($response, ['avatar' => 'picture']))->getAvatarUrl());

        ResourceOwner::setFields(['avatar' => 'avatar']);
        $this->assertSame('https://example.com/a.png', (new ResourceOwner($response))->getAvatarUrl());
    }

    #[Test]
    public function the_avatar_must_be_an_absolute_http_url(): void
    {
        foreach (['/storage/a.png', 'a.png', '//example.com/a.png', 'ftp://example.com/a.png', 'javascript:alert(1)', 'http://example.com:99999/a.png', 'https://exa mple.com/a.png'] as $url) {
            $this->assertNull((new ResourceOwner(['avatar' => $url], ['avatar' => 'avatar']))->getAvatarUrl(), $url);
        }

        $this->assertSame('http://example.com/a.png', (new ResourceOwner(['avatar' => 'http://example.com/a.png'], ['avatar' => 'avatar']))->getAvatarUrl());
    }

    #[Test]
    public function configured_names_win_over_set_fields_which_win_over_the_defaults(): void
    {
        ResourceOwner::setFields(['id' => 'sub', 'email' => 'mail']);

        $owner = new ResourceOwner(
            ['id' => 1, 'sub' => 2, 'uuid' => 3, 'email' => 'default@example.com', 'mail' => 'set@example.com'],
            ['id' => 'uuid', 'email' => '']
        );

        $this->assertSame('3', $owner->getId());
        $this->assertSame('set@example.com', $owner->getEmail());
    }

    #[Test]
    public function dot_notation_reads_nested_values(): void
    {
        $owner = new ResourceOwner(['data' => ['user' => ['id' => 'x1']]], ['id' => 'data.user.id']);

        $this->assertSame('x1', $owner->getId());
    }

    #[Test]
    public function only_non_zero_integer_or_non_empty_string_ids_are_used(): void
    {
        $this->assertSame('007', (new ResourceOwner(['id' => '007']))->getId());

        foreach ([true, false, 1.0, 2.5, '', [], null, 0, '0'] as $id) {
            $this->assertNull((new ResourceOwner(['id' => $id]))->getId(), var_export($id, true));
        }
    }

    #[Test]
    public function missing_or_non_text_values_are_null(): void
    {
        $owner = new ResourceOwner(['email' => '', 'name' => ['first' => 'a']]);

        $this->assertNull($owner->getId());
        $this->assertNull($owner->getEmail());
        $this->assertNull($owner->getName());
        $this->assertNull($owner->getAvatarUrl());
    }
}
