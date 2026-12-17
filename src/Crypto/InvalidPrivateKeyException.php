<?php declare(strict_types = 1);

namespace SlevomatCsobGateway\Crypto;

use RuntimeException;
use Throwable;

class InvalidPrivateKeyException extends RuntimeException
{

	public function __construct(?Throwable $previous = null)
	{
		parent::__construct(
			'Private key could not be loaded. Please make sure that it is a valid private key in PEM format and that the password is correct.',
			0,
			$previous,
		);
	}

}
