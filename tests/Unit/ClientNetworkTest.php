<?php

namespace Tests\Unit;

use App\Support\ClientNetwork;
use PHPUnit\Framework\TestCase;

class ClientNetworkTest extends TestCase
{
    public function test_ipv4_stays_the_address_and_ipv6_becomes_its_block(): void
    {
        $this->assertSame('203.0.113.9', ClientNetwork::key('203.0.113.9'));
        $this->assertSame('203.0.113.9', ClientNetwork::wide('203.0.113.9'));
        $this->assertSame('203.0.113.9', ClientNetwork::key('::ffff:203.0.113.9'));

        $this->assertSame('2001:db8:1:2::/64', ClientNetwork::key('2001:db8:1:2:aaaa:bbbb:cccc:dddd'));
        $this->assertSame('2001:db8:1:2::/64', ClientNetwork::key('2001:0DB8:0001:0002::1'));
        $this->assertSame('2001:db8:1::/48', ClientNetwork::wide('2001:db8:1:2::1'));

        $this->assertSame('', ClientNetwork::key(null));
        $this->assertSame('non-un-ip', ClientNetwork::key('non-un-ip'));
    }
}
