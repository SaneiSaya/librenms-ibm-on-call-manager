<?php

namespace LibreNMS\Tests\Unit\Alert\Transports;

use App\Models\AlertTransport;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use LibreNMS\Alert\Transport;
use LibreNMS\Exceptions\AlertTransportDeliveryException;
use LibreNMS\Tests\TestCase;

final class IbmocmTest extends TestCase
{
    private const URL = 'https://example.invalid/webhook/synthetic-secret';

    private function transport(): Transport
    {
        return new Transport\Ibmocm(new AlertTransport([
            'transport_config' => ['ocm-url' => self::URL],
        ]));
    }

    public function testSuccessfulDeliveryPreservesOriginalJsonPayload(): void
    {
        Http::fake(['*' => Http::response('', 202)]);
        $payload = ['title' => 'Test alert', 'state' => 1, 'msg' => 'Synthetic alert'];

        $this->assertTrue($this->transport()->deliverAlert($payload));
        Http::assertSentCount(1);
        Http::assertSent(function (Request $request) use ($payload): bool {
            return $request->url() === self::URL &&
                $request->method() === 'POST' &&
                $request->hasHeader('Content-Type', 'application/json') &&
                $request->data() === $payload;
        });
    }

    public function testRejectedDeliveryDoesNotExposeResponseBody(): void
    {
        Http::fake(['*' => Http::response('synthetic-secret', 400)]);

        try {
            $this->transport()->deliverAlert(['title' => 'Test alert']);
            $this->fail('Expected a delivery failure.');
        } catch (AlertTransportDeliveryException $e) {
            $this->assertSame(400, $e->getCode());
            $this->assertStringNotContainsString('synthetic-secret', $e->getMessage());
        }

        Http::assertSentCount(1);
    }

    public function testConnectionFailureDoesNotExposeWebhookUrl(): void
    {
        Http::fake(function (): never {
            throw new ConnectionException('Failed connection to ' . self::URL);
        });

        try {
            $this->transport()->deliverAlert(['title' => 'Test alert']);
            $this->fail('Expected a connection failure.');
        } catch (AlertTransportDeliveryException $e) {
            $this->assertSame(0, $e->getCode());
            $this->assertStringNotContainsString('synthetic-secret', $e->getMessage());
            $this->assertNull($e->getPrevious());
        }
    }

    public function testWebhookUrlIsMaskedInTransportDetails(): void
    {
        $details = $this->transport()->displayDetails();
        $this->assertStringContainsString('Webhook URL', $details);
        $this->assertStringNotContainsString(self::URL, $details);
    }
}
