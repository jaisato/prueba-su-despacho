<?php

declare(strict_types=1);

namespace Tests\Api\Ui\Controller\User;

use App\Domain\ValueObject\EmailAddress;
use App\Infrastructure\Factory\User\UserWebFactory;
use Symfony\Component\HttpFoundation\Response;
use Tests\Api\Ui\Controller\ControllerTest;

use function bin2hex;
use function json_decode;
use function json_encode;
use function random_bytes;
use function sprintf;

/**
 * POST /api/login: el email y la contraseña de una cuenta a cambio de un JWT.
 *
 * @group login
 */
class LoginControllerTest extends ControllerTest
{
    /** La contraseña de UserWebFactory::getDefaults(). */
    private const PASSWORD = '123456789';

    public function setUp(): void
    {
        parent::initClient();
    }

    public function testTheRightPasswordGetsAToken(): void
    {
        $email = $this->newAccount();

        $body = $this->login($email, self::PASSWORD);

        self::assertResponseIsSuccessful();
        self::assertNotEmpty($body['token'] ?? null);
    }

    /**
     * Las contraseñas no se podían probar más rápido de lo que el servidor
     * contesta: el firewall del login no tenía límite de intentos. Tras cinco
     * fallos en un minuto con el mismo email desde la misma dirección, el
     * login se niega aunque llegue la contraseña buena, hasta que pasa el
     * minuto.
     */
    public function testRepeatedWrongPasswordsLockTheLoginForAWhile(): void
    {
        $email = $this->newAccount();

        for ($intento = 1; $intento <= 5; $intento++) {
            $body = $this->login($email, 'no-es-la-contraseña');

            self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
            self::assertStringNotContainsString('Too many', (string) ($body['message'] ?? ''));
        }

        $body = $this->login($email, self::PASSWORD);

        self::assertResponseStatusCodeSame(Response::HTTP_UNAUTHORIZED);
        self::assertArrayNotHasKey('token', $body);
        self::assertStringContainsString('Too many failed login attempts', (string) ($body['message'] ?? ''));
    }

    public function testTheLimitIsPerAccount(): void
    {
        $bloqueada = $this->newAccount();
        for ($intento = 1; $intento <= 5; $intento++) {
            $this->login($bloqueada, 'no-es-la-contraseña');
        }

        $body = $this->login($this->newAccount(), self::PASSWORD);

        self::assertResponseIsSuccessful();
        self::assertNotEmpty($body['token'] ?? null);
    }

    private function newAccount(): string
    {
        $email = sprintf('login-%s@example.com', bin2hex(random_bytes(8)));
        UserWebFactory::createOne(['emailAddress' => EmailAddress::fromString($email)]);

        return $email;
    }

    /**
     * @return array<string, mixed>
     */
    private function login(string $email, string $password): array
    {
        $this->client->request(
            'POST',
            $this->router->generate('api_login'),
            server: ['CONTENT_TYPE' => 'application/json'],
            content: (string) json_encode(['email' => $email, 'password' => $password])
        );

        return (array) json_decode((string) $this->client->getResponse()->getContent(), true);
    }
}
