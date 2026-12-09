<?php

declare(strict_types=1);

namespace Tests;

use PHPUnit\Framework\Attributes\CoversNothing;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Ticket;
use Qase\PHPUnitReporter\Attributes\Tags;

#[Group('api'), CoversNothing]
class GroupsFixture
{
    #[Group('smoke'), Tags('smoke', 'manual')]
    public function testWithGroupAndTags(): void {}

    #[Ticket('BUG-1')]
    public function testWithTicket(): void {}

    public function testWithClassGroupOnly(): void {}
}
