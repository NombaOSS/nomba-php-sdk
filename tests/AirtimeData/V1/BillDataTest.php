<?php

declare(strict_types=1);

namespace Nomba\Tests\AirtimeData\V1;

use Nomba\Tests\TestCase;

final class BillDataTest extends TestCase
{
    public function testGetDataPlansPutsTheTelcoInThePath(): void
    {
        $this->nomba->billData->getDataPlans('mtn');
        $this->assertSame(['GET', 'https://api.nomba.com/v1/bill/data-plan/mtn'], [$this->api()['method'], $this->api()['url']]);
    }

    public function testBadPathIdsAreRejected(): void
    {
        $this->assertRejectsBadIds(fn ($id) => $this->nomba->billData->getDataPlans($id));
    }
}
