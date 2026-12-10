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
        $owner = new ResourceOwner(['id' => 5, 'email' => 'a@example.com', 'name' => 'alice', 'avatar' => 'https://example.com/a.png']);

        $this->assertSame(5, $owner->getId());
        $this->assertSame('a@example.com', $owner->getEmail());
        $this->assertSame('alice', $owner->getName());
        $this->assertSame('https://example.com/a.png', $owner->getAvatarUrl());
    }

    #[Test]
    public function configured_names_win_over_set_fields_which_win_over_the_defaults(): void
    {
        ResourceOwner::setFields(['id' => 'sub', 'email' => 'mail']);

        $owner = new ResourceOwner(
            ['id' => 1, 'sub' => 2, 'uuid' => 3, 'email' => 'default@example.com', 'mail' => 'set@example.com'],
            ['id' => 'uuid', 'email' => '']
        );

        $this->assertSame(3, $owner->getId());
        $this->assertSame('set@example.com', $owner->getEmail());
    }

    #[Test]
    public function dot_notation_reads_nested_values(): void
    {
        $owner = new ResourceOwner(['data' => ['user' => ['id' => 'x1']]], ['id' => 'data.user.id']);

        $this->assertSame('x1', $owner->getId());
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
