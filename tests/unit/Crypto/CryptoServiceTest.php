<?php declare(strict_types = 1);

namespace SlevomatCsobGateway\Crypto;

use PHPUnit\Framework\TestCase;
use function file_get_contents;
use function openssl_pkey_export;
use function openssl_pkey_get_private;
use function print_r;

class CryptoServiceTest extends TestCase
{

	private CryptoService $cryptoService;

	protected function setUp(): void
	{
		$this->cryptoService = new CryptoService(
			__DIR__ . '/../../keys/client.key',
			__DIR__ . '/../../keys/client.pub',
		);
	}

	/**
	 * @return mixed[]
	 */
	public static function getSignDataData(): array
	{
		return [
			[
				[
					'name' => 'foo',
					'id' => 123,
					'cart' => [
						[
							'price' => 99,
							'name' => 'foo product',
						],
						[
							'name' => 'bar product',
						],
					],
					'description' => 'order description',
				],
				'YlsQZVFnYZTu9oqsRTtPCBz8EDVfvPq52LZs3DxuOP7p3UGQA+Eu2Q9G/xNB4Sb0WwxSrt17yUmvjCa4vxeU5rGc19Pvv+4jznkL7DWdhETSVzChomxOwmuZ0mM3yWepMgxjZgo/j31ilv+8JMItvG4270qZ99Vfl4MWo45vI7bqqA6eUaNYk6rL76gFkRNcwTfHmP9iRMOo1N6wtmaedlbqAEvvflVfLnyyRXhT7B9iJYMGXIh4LxvbLQfC8YuJKbW+D2coVcobeFrO4lX7uLGXSMYP2o0QW6U+WH3NyFtL3Unh2qJCKnoBRVKAsiQLfxk68wfBwrFdC6O5D+show==',
				true,
				new SignatureDataFormatter([
					'id' => null,
					'name' => null,
					'cart' => [
						[
							'name' => null,
							'price' => null,
						],
					],
					'description' => null,
				]),
			],
			[
				[
					'merchantId' => '012345',
					'orderNo' => '5547',
					'dttm' => '20140425131559',
				],
				'invalidSignature',
				false,
				new SignatureDataFormatter([]),
			],
		];
	}

	/**
	 * @dataProvider getSignDataData
	 *
	 * @param mixed[] $data
	 */
	public function testSignData(array $data, string $expectedSignature, bool $valid, SignatureDataFormatter $signatureDataFormatter): void
	{
		$signature = $this->cryptoService->signData($data, $signatureDataFormatter);

		if ($valid) {
			self::assertSame($expectedSignature, $signature);
		} else {
			self::assertNotSame($expectedSignature, $signature);
		}
	}

	/**
	 * @dataProvider getSignDataData
	 *
	 * @param mixed[] $data
	 */
	public function testSignDataWithPrivateKeyFromString(array $data, string $expectedSignature, bool $valid, SignatureDataFormatter $signatureDataFormatter): void
	{
		$cryptoService = CryptoService::createFromPrivateKey(
			(string) file_get_contents(__DIR__ . '/../../keys/client.key'),
			__DIR__ . '/../../keys/client.pub',
		);

		$signature = $cryptoService->signData($data, $signatureDataFormatter);

		if ($valid) {
			self::assertSame($expectedSignature, $signature);
		} else {
			self::assertNotSame($expectedSignature, $signature);
		}

		self::assertTrue($cryptoService->verifyData($data, $signature, $signatureDataFormatter));
	}

	public function testSignDataWithEncryptedPrivateKeyFromString(): void
	{
		$privateKey = openssl_pkey_get_private((string) file_get_contents(__DIR__ . '/../../keys/client.key'));
		self::assertNotFalse($privateKey);
		self::assertTrue(openssl_pkey_export($privateKey, $encryptedPrivateKey, 'secret'));

		$data = ['merchantId' => '012345'];
		$signatureDataFormatter = new SignatureDataFormatter(['merchantId' => null]);

		$cryptoService = CryptoService::createFromPrivateKey($encryptedPrivateKey, __DIR__ . '/../../keys/client.pub', 'secret');
		$signature = $cryptoService->signData($data, $signatureDataFormatter);

		self::assertSame($this->cryptoService->signData($data, $signatureDataFormatter), $signature);

		$this->expectException(InvalidPrivateKeyException::class);
		CryptoService::createFromPrivateKey($encryptedPrivateKey, __DIR__ . '/../../keys/client.pub', 'wrong');
	}

	public function testInvalidPrivateKeyFromString(): void
	{
		$privateKey = 'invalid private key content';

		try {
			CryptoService::createFromPrivateKey($privateKey, __DIR__ . '/../../keys/client.pub');
			self::fail();

		} catch (InvalidPrivateKeyException $e) {
			self::assertStringNotContainsString($privateKey, $e->getMessage());
		}
	}

	public function testFileReferenceIsRejectedAsPrivateKeyFromString(): void
	{
		$this->expectException(InvalidPrivateKeyException::class);
		CryptoService::createFromPrivateKey('file://' . __DIR__ . '/../../keys/client.key', __DIR__ . '/../../keys/client.pub');
	}

	public function testPrivateKeyFromStringIsNotRetained(): void
	{
		$privateKey = (string) file_get_contents(__DIR__ . '/../../keys/client.key');
		$privateKeyPassword = 'notRetainedPassword';

		$cryptoService = CryptoService::createFromPrivateKey($privateKey, __DIR__ . '/../../keys/client.pub', $privateKeyPassword);

		$dump = print_r($cryptoService, true);
		self::assertStringNotContainsString('PRIVATE KEY', $dump);
		self::assertStringNotContainsString($privateKeyPassword, $dump);
	}

	public function testExceptions(): void
	{
		$cryptoService = new CryptoService(
			__DIR__ . '/invalid-key.key',
			__DIR__ . '/invalid-key.key',
		);

		try {
			$cryptoService->signData([], new SignatureDataFormatter([]));
			self::fail();

		} catch (PrivateKeyFileException $e) {
			self::assertSame(__DIR__ . '/invalid-key.key', $e->getPrivateKeyFile());
		}

		try {
			$cryptoService->verifyData([], 'fooSignature', new SignatureDataFormatter([]));
			self::fail();

		} catch (PublicKeyFileException $e) {
			self::assertSame(__DIR__ . '/invalid-key.key', $e->getPublicKeyFile());
		}
	}

	/**
	 * @runInSeparateProcess
	 */
	public function testExceptions2(): void
	{
		include __DIR__ . '/GlobalFunctionsMock.php';

		$cryptoService = new CryptoService(
			__DIR__ . '/../../keys/client.key',
			__DIR__ . '/../../keys/bank.pub',
		);

		try {
			$cryptoService->signData([], new SignatureDataFormatter([]));
			self::fail();

		} catch (SigningFailedException $e) {
			self::assertSame([], $e->getData());
		}

		try {
			$cryptoService->verifyData([], 'fooSignature', new SignatureDataFormatter([]));
			self::fail();

		} catch (VerificationFailedException $e) {
			self::assertSame([], $e->getData());
			self::assertSame('error_message', $e->getErrorMessage());
		}
	}

	/**
	 * @dataProvider getSignDataData
	 *
	 * @param mixed[] $data
	 */
	public function testVerifyData(array $data, string $signature, bool $valid, SignatureDataFormatter $signatureDataFormatter): void
	{
		if ($valid) {
			self::assertTrue($this->cryptoService->verifyData($data, $signature, $signatureDataFormatter));
		} else {
			self::assertFalse($this->cryptoService->verifyData($data, $signature, $signatureDataFormatter));
		}
	}

}
