<?php

namespace pocketmine\network\rcon;

use pocketmine\utils\Binary;

/** Non-blocking, one-frame-at-a-time I/O for a single RCON client. */
final class RCONConnection{
	const MAX_REQUEST_SIZE = 65535;
	const MAX_RESPONSE_SIZE = 1024 * 1024;
	const FRAME_TIMEOUT = 5.0;
	private const MIN_SIZE = 10;
	private const WRITE_CHUNK_SIZE = 16 * 1024;

	private $socket;
	private $input = "";
	private $bodySize = null;
	private $readDeadline = null;
	private $output = "";
	private $writeOffset = 0;
	private $writeDeadline;

	public function __construct($socket){
		$this->socket = $socket; // Caller sets non-blocking mode before handing off ownership.
	}

	/** @return array|null|false Complete frame, not ready, or close connection. */
	public function readPacket(float $now){
		if($this->readDeadline !== null and $now >= $this->readDeadline){
			return false;
		}

		while(true){
			$remaining = ($this->bodySize ?? 4) - strlen((string) $this->input);
			$data = @socket_read($this->socket, $remaining, PHP_BINARY_READ);
			if($data === false){
				return $this->isRetryable() ? null : false;
			}
			if($data === ""){
				return false;
			}
			if($this->readDeadline === null){
				$this->readDeadline = $now + self::FRAME_TIMEOUT;
			}
			$this->input .= $data;
			if(strlen((string) $data) !== $remaining){
				return null;
			}

			if($this->bodySize === null){
				$this->bodySize = Binary::readLInt($this->input);
				if($this->bodySize < self::MIN_SIZE or $this->bodySize > self::MAX_REQUEST_SIZE){
					return false;
				}
				$this->input = "";
				continue;
			}

			if(substr($this->input, -2) !== "\x00\x00"){
				return false;
			}
			$packet = [Binary::readLInt(substr($this->input, 0, 4)), Binary::readLInt(substr($this->input, 4, 4)), substr($this->input, 8, -2)];
			$this->input = "";
			$this->bodySize = null;
			$this->readDeadline = null;
			return $packet;
		}
	}

	public function queuePacket(int $requestID, int $packetType, string $payload, float $now) : bool{
		$size = strlen((string) $payload) + self::MIN_SIZE;
		if($this->output !== "" or $size > self::MAX_RESPONSE_SIZE){
			return false;
		}
		$this->output = Binary::writeLInt($size) . Binary::writeLInt($requestID) . Binary::writeLInt($packetType) . $payload . "\x00\x00";
		$this->writeDeadline = $now + self::FRAME_TIMEOUT;
		return true;
	}

	/** @return bool|null Flushed (or empty), close connection, or retry later. */
	public function flush(float $now){
		if($this->output === ""){
			return true;
		}
		if($now >= $this->writeDeadline){
			return false;
		}
		$flags = defined("MSG_NOSIGNAL") ? MSG_NOSIGNAL : 0;
		$chunk = substr($this->output, $this->writeOffset, self::WRITE_CHUNK_SIZE);
		$written = @socket_send($this->socket, $chunk, strlen($chunk), $flags);
		if($written === false){
			return $this->isRetryable() ? null : false;
		}
		if($written === 0){
			return false;
		}
		$this->writeOffset += $written;
		if($this->writeOffset < strlen($this->output)){
			return null;
		}
		$this->output = "";
		$this->writeOffset = 0;
		return true;
	}

	public function close(){
		socket_close($this->socket);
	}

	private function isRetryable() : bool{
		$error = socket_last_error($this->socket);
		socket_clear_error($this->socket);
		return $error === SOCKET_EWOULDBLOCK or $error === SOCKET_EINTR or (defined("SOCKET_EAGAIN") and $error === SOCKET_EAGAIN);
	}
}
