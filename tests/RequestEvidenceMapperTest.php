<?php

namespace Shirahcan\QaKit\Tests;

use PHPUnit\Framework\TestCase;
use Shirahcan\QaKit\Register\RequestEvidenceMapper;

class RequestEvidenceMapperTest extends TestCase
{
    public function test_each_outcome_maps_to_the_keys_the_route_extractor_writes(): void
    {
        $m = new RequestEvidenceMapper;
        $this->assertSame(['route:POST api/v1/x', 'route:POST api/v1/x#role:client:allowed'], $m->keys('post', '/api/v1/x', 201, [], ['client']));
        $this->assertSame(['route:POST api/v1/x', 'route:POST api/v1/x#refuse:422', 'route:POST api/v1/x#field:email', 'route:POST api/v1/x#field:items.*.name'],
            $m->keys('POST', 'api/v1/x', 422, ['email', 'items.0.name', 'items.3.name']));
        $this->assertSame(['route:DELETE api/v1/x', 'route:DELETE api/v1/x#refuse:403', 'route:DELETE api/v1/x#role:partner:denied'], $m->keys('DELETE', 'api/v1/x', 403, [], ['partner']));
        $this->assertSame(['route:GET api/v1/x', 'route:GET api/v1/x#refuse:404'], $m->keys('GET', 'api/v1/x', 404));
        $this->assertSame(['route:GET api/v1/x'], $m->keys('GET', 'api/v1/x', 500, [], ['client']));
    }
}
