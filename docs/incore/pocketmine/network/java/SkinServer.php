<?php

/*
 * Serves Minecraft PE skins as PNG images over the Java port itself.
 *
 * The Java 1.8.9 client can only load a player skin through an HTTP URL
 * (the "textures" property of S38 Player List Item), it has no way to
 * receive raw RGBA pixels. This class bridges that gap WITHOUT opening a
 * second TCP port:
 *
 *   - JavaInterface accepts every connection on the Java port and peeks the
 *     first 4 bytes. Anything that starts with an HTTP verb is handed to
 *     handleConnection() here instead of becoming a JavaSession, so skins
 *     are served on the exact port the client is already connected to.
 *     No extra port, no extra firewall rule.
 *
 *   - publish(uuid, rgbaBytes) converts a 0.14 skin (64x32 or 64x64 RGBA)
 *     into a PNG and caches it
 *   - urlFor(host, port, uuid) builds http://<host>:<port>/skin/<uuid>.png
 *     where host/port come from the client's own handshake, i.e. the only
 *     endpoint it can actually reach
 */

namespace pocketmine\network\java;

use pocketmine\Server;

class SkinServer{

	/** @var int hard cap so a busy server cannot leak memory on skins */
	private const MAX_CACHED_SKINS = 512;

	/** @var int how many skin downloads may be in flight at once */
	private const MAX_PENDING_CONNS = 32;

	/** @var int give up on a request that never finishes its headers */
	private const REQUEST_TIMEOUT = 10;

	/** @var Server */
	private $server;

	/** @var int TCP port that also serves the skins (the Java port) */
	private $port = 0;

	/** @var bool true once JavaInterface has bound its listener */
	private $enabled = false;

	/** @var resource[] connections handed over by JavaInterface */
	private $clients = [];

	/** @var array<string, array{conn: resource, buffer: string, time: int}> */
	private $pending = [];

	/** @var array<string, string> key (uuid hex, no dashes) => PNG bytes */
	private $skins = [];

	public function __construct(Server $server){
		$this->server = $server;
	}

	/**
	 * Called by JavaInterface once its listener is bound. There is no port
	 * of our own: we simply answer HTTP on the Java port.
	 */
	public function setEndpoint(int $port) : void{
		$this->port = $port;
		$this->enabled = ($port > 0);
	}

	public function getPort() : int{
		return $this->port;
	}

	/**
	 * True when the Java listener is up, i.e. skins can actually be served.
	 */
	public function isRunning() : bool{
		return $this->enabled;
	}

	/**
	 * Take over an already accepted connection that turned out to be an
	 * HTTP request (a skin download from the client).
	 */
	public function handleConnection($conn) : bool{
		if(!$this->enabled or !\is_resource($conn)){
			return false;
		}
		if(\count($this->pending) >= self::MAX_PENDING_CONNS){
			return false;
		}
		\stream_set_blocking($conn, false);
		$id = self::resourceId($conn);
		$this->clients[$id] = $conn;
		$this->pending[$id] = ["conn" => $conn, "buffer" => "", "time" => \time()];
		return true;
	}

	/**
	 * Stable key for a stream resource (resources cannot be array keys).
	 */
	private static function resourceId($conn) : string{
		if(\is_object($conn)){
			return (string) \spl_object_id($conn);
		}
		if(\function_exists("get_resource_id")){
			return (string) \get_resource_id($conn);
		}
		return (string) (int) $conn;
	}

	/**
	 * Register a PE skin. $skinData is raw RGBA (64x32x4 = 8192 bytes or
	 * 64x64x4 = 16384 bytes).
	 */
	public function publish(string $key, string $skinData, bool $isSlim = false) : bool{
		$len = \strlen($skinData);
		if($len === 8192){
			$width = 64;
			$height = 32;
		}elseif($len === 16384){
			$width = 64;
			$height = 64;
		}else{
			return false;
		}
		$png = self::rgbaToPng($skinData, $width, $height);
		if($png === null){
			return false;
		}
		if(\count($this->skins) >= self::MAX_CACHED_SKINS){
			\array_shift($this->skins); // drop the oldest entry
		}
		$this->skins[$key] = $png;
		return true;
	}

	public function has(string $key) : bool{
		return isset($this->skins[$key]);
	}

	/**
	 * Build the public URL for a cached skin.
	 *
	 * $host and $port are taken from the client's own handshake packet, so
	 * the URL always points back at the endpoint the client is already
	 * talking to -- no separate skin port is involved.
	 */
	public function urlFor(string $host, string $key, int $port = 0) : string{
		$host = \trim($host);
		if($host === ""){
			return "";
		}
		// Normalise the address: drop a port the player may have typed,
		// and bracket IPv6 literals (they always carry at least two colons).
		if(\substr($host, 0, 1) === "["){
			$end = \strpos($host, "]");
			if($end !== false){
				$host = \substr($host, 0, $end + 1);
			}
		}elseif(\substr_count($host, ":") === 1){
			$host = (string) \strstr($host, ":", true); // "host:port"
		}elseif(\substr_count($host, ":") > 1){
			$host = "[" . $host . "]"; // bare IPv6 literal
		}
		$usePort = $port > 0 ? $port : $this->port;
		if($usePort <= 0 or $usePort === 80){
			return "http://" . $host . "/skin/" . $key . ".png";
		}
		return "http://" . $host . ":" . $usePort . "/skin/" . $key . ".png";
	}

	/**
	 * Called from JavaInterface::process() every tick.
	 */
	public function tick(){
		if(!$this->enabled or \count($this->pending) === 0){
			return;
		}

		$now = \time();
		foreach($this->pending as $id => $state){
			$conn = $state["conn"];
			if(!\is_resource($conn)){
				$this->drop($id);
				continue;
			}

			$data = @\fread($conn, 4096);
			if($data !== false and $data !== ""){
				$this->pending[$id]["buffer"] .= $data;
				$this->pending[$id]["time"] = $now;
			}

			$buffer = $this->pending[$id]["buffer"];
			$done = \strpos($buffer, "\r\n\r\n") !== false
				or \strpos($buffer, "\n\n") !== false
				or \strlen($buffer) > 8192;

			if($done){
				$this->respond($conn, $buffer);
				$this->drop($id);
				continue;
			}

			if($data === "" and \feof($conn)){
				// client hung up mid-request
				$this->drop($id);
				continue;
			}

			if($now - $this->pending[$id]["time"] > self::REQUEST_TIMEOUT){
				$this->drop($id);
			}
		}
	}

	private function drop(string $id) : void{
		if(isset($this->clients[$id]) and \is_resource($this->clients[$id])){
			@\fclose($this->clients[$id]);
		}
		unset($this->clients[$id], $this->pending[$id]);
	}

	private function respond($conn, string $request) : void{
		$line = \strtok($request, "\r\n");
		if($line === false){
			return;
		}
		$parts = \preg_split('/\s+/', $line);
		$path = isset($parts[1]) ? (string) $parts[1] : "";

		if(\preg_match('#^/skin/([A-Za-z0-9_\-]{1,64})\.png$#', $path, $m) === 1){
			$key = $m[1];
			if(isset($this->skins[$key])){
				$body = $this->skins[$key];
				$header = "HTTP/1.1 200 OK\r\n"
					. "Content-Type: image/png\r\n"
					. "Content-Length: " . \strlen($body) . "\r\n"
					. "Cache-Control: public, max-age=3600\r\n"
					. "Connection: close\r\n\r\n";
				@\fwrite($conn, $header . $body);
				return;
			}
		}

		$body = "Not Found";
		$header = "HTTP/1.1 404 Not Found\r\n"
			. "Content-Type: text/plain\r\n"
			. "Content-Length: " . \strlen($body) . "\r\n"
			. "Connection: close\r\n\r\n";
		@\fwrite($conn, $header . $body);
	}

	public function shutdown(){
		foreach($this->pending as $id => $state){
			if(isset($this->clients[$id]) and \is_resource($this->clients[$id])){
				@\fclose($this->clients[$id]);
			}
		}
		$this->clients = [];
		$this->pending = [];
		$this->enabled = false;
	}

	// ------------------------------------------------------------------
	// PNG encoding (no GD dependency)
	// ------------------------------------------------------------------

	/**
	 * Encode raw RGBA pixels as a PNG (8-bit, colour type 6, filter 0 rows).
	 */
	public static function rgbaToPng(string $rgba, int $width, int $height) : ?string{
		if($width <= 0 or $height <= 0 or \strlen($rgba) !== $width * $height * 4){
			return null;
		}

		$raw = "";
		$stride = $width * 4;
		for($y = 0; $y < $height; ++$y){
			$raw .= "\x00" . \substr($rgba, $y * $stride, $stride);
		}

		$png = "\x89PNG\r\n\x1a\n";
		$png .= self::pngChunk("IHDR", \pack("NNC5", $width, $height, 8, 6, 0, 0, 0));
		$png .= self::pngChunk("IDAT", (string) \gzcompress($raw, 9));
		$png .= self::pngChunk("IEND", "");
		return $png;
	}

	private static function pngChunk(string $type, string $data) : string{
		return \pack("N", \strlen($data)) . $type . $data . \pack("N", \crc32($type . $data));
	}
}
