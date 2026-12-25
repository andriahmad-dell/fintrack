<?php

declare(strict_types=1);

namespace FinTrack\Tests\Security;

use FinTrack\Domain\Finance\Account;
use FinTrack\Domain\Finance\AccountService;
use FinTrack\Domain\Finance\AccountValidationException;
use FinTrack\Http\Controllers\AccountController;
use FinTrack\Http\Middleware\SecurityMiddleware;
use FinTrack\Http\Router;
use FinTrack\Persistence\AccountRepository;
use FinTrack\Support\ErrorHandler;
use PHPUnit\Framework\TestCase;

final class AccountSecurityTest extends TestCase
{
    private const OWNER_ID = '42';
    private const CSRF_TOKEN = 'f3a8152f40f8c66ad7955bed8b749e8a10c0e7b5f9c0f2e8d2f0e8b3a7d6f1c2';

    public function testAcceptsOnlyMaskedSuffixOrNonIdentifyingLabel(): void
    {
        foreach (['****1234', '•• 5678', 'ending 4321', 'Main salary account', null, ''] as $safe) {
            $repository = $this->createMock(AccountRepository::class);
            $expected = ($safe === null || $safe === '') ? null : $safe;
            $repository->expects(self::once())
                ->method('createAccount')
                ->willReturn(new Account('10', self::OWNER_ID, 'Wallet', 'Provider', 'digital_wallet', $expected, '0', '2098-01-01'));

            $service = new AccountService($repository);
            $account = $service->createAccount(self::OWNER_ID, [
                'name' => 'Wallet',
                'provider' => 'Provider',
                'account_type' => 'digital_wallet',
                'identifier_masked' => $safe,
                'opening_balance' => '0',
                'opening_date' => '2098-01-01',
            ]);
            self::assertSame($expected, $account->identifierMasked);
        }
    }

    public function testRejectsFullIdentifiersAndCredentialsWithoutStoringOrEchoing(): void
    {
        $repository = $this->createMock(AccountRepository::class);
        $repository->expects(self::never())->method('createAccount');
        $repository->expects(self::never())->method('updateAccount');
        $service = new AccountService($repository);
        $router = new Router(new ErrorHandler(static function (): void {
        }), new SecurityMiddleware());
        (new AccountController($service))->registerRoutes($router);

        $badIdentifiers = [
            '1234567890',
            '4111-1111-1111-1234',
            '081234567890',
            'GB29NWBK60161331926819',
            '123456',
            'PIN 9988',
            'CVV 456',
            'password123',
        ];

        foreach ($badIdentifiers as $value) {
            $response = $router->dispatch('POST', '/accounts', $this->context([
                'name' => 'Main Bank',
                'account_type' => 'bank',
                'identifier_masked' => $value,
                'opening_balance' => '0',
                'opening_date' => '2098-01-01',
            ]));

            self::assertSame(422, $response->status(), 'Expected rejection for: ' . $value);
            self::assertStringNotContainsString($value, $response->body(), 'Prohibited identifier value was echoed.');
        }

        $prohibitedPayloads = [
            ['password' => 'SuperSecretPass99'],
            ['pin' => '654321'],
            ['cvv' => '812'],
            ['cvc' => '812'],
            ['card_number' => '4111111111111234'],
            ['account_number' => '001122334455'],
            ['wallet_number' => '081234567890'],
            ['full_identifier' => '998877665544'],
            ['iban' => 'DE89370400440532013000'],
            ['otp' => '482913'],
        ];

        foreach ($prohibitedPayloads as $extra) {
            $secretValue = (string) reset($extra);
            $createRes = $router->dispatch('POST', '/accounts', $this->context(array_merge([
                'name' => 'Main Bank',
                'account_type' => 'bank',
                'opening_balance' => '0',
                'opening_date' => '2098-01-01',
            ], $extra)));
            self::assertSame(422, $createRes->status());
            self::assertStringNotContainsString($secretValue, $createRes->body());

            $updateRes = $router->dispatch('PATCH', '/accounts/10', $this->context($extra));
            self::assertSame(422, $updateRes->status());
            self::assertStringNotContainsString($secretValue, $updateRes->body());
        }

        try {
            $service->createTransaction(self::OWNER_ID, [
                'transaction_type' => 'expense',
                'amount' => '1000',
                'date' => '2098-01-10',
                'category' => 'Food',
                'pin' => '112233',
            ]);
            self::fail('Credential field on transaction was accepted.');
        } catch (AccountValidationException $exception) {
            self::assertSame('pin', $exception->field);
            self::assertStringNotContainsString('112233', $exception->getMessage());
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array<string, mixed>
     */
    private function context(array $body): array
    {
        return [
            'session' => ['user_id' => self::OWNER_ID, 'csrf_token' => self::CSRF_TOKEN],
            'csrf_request_token' => self::CSRF_TOKEN,
            'csrf_token' => self::CSRF_TOKEN,
            'query' => [],
            'body' => $body + ['_csrf' => self::CSRF_TOKEN],
        ];
    }
}
