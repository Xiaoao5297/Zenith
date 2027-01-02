<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗██║██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╔╝██║  ██║███████╗
 * ╚═╝╚═╝  ╚═══╝ ╚═════╝ ╚═════╝ ╚═╝  ╚═╝╚══════╝
 *
 * Base DataPacket for the Minecraft: PE 0.8.x protocol layer (RakNet protocol 14).
*/

namespace pocketmine\network\protocol\v14;

use pocketmine\item\Item;
use pocketmine\utils\Binary;

abstract class DataPacket extends \stdClass{

	const NETWORK_ID = 0;

	public $offset = 0;
	public $buffer = "";
	public $isEncoded = false;
	private $channel = 0;

	public function pid(){
		return $this::NETWORK_ID;
	}

	abstract public function encode();

	abstract public function decode();

	protected function reset(){
		$this->buffer = \chr($this::NETWORK_ID);
		$this->offset = 0;
	}

	public function setChannel($channel){
		$this->channel = (int) $channel;
		return $this;
	}

	public function getChannel(){
		return $this->channel;
	}

	public function setBuffer($buffer = null, $offset = 0){
		$this->buffer = $buffer;
		$this->offset = (int) $offset;
	}

	public function getOffset(){
		return $this->offset;
	}

	public function getBuffer(){
		return $this->buffer;
	}

	protected function get($len){
		if($len < 0){
			$this->offset = \strlen($this->buffer) - 1;
			return "";
		}elseif($len === true){
			return \substr($this->buffer, $this->offset);
		}

		return $len === 1 ? $this->buffer[$this->offset++] : \substr($this->buffer, ($this->offset += $len) - $len, $len);
	}

	protected function put($str){
		$this->buffer .= $str;
	}

	protected function getLong(){
		return Binary::readLong($this->get(8));
	}

	protected function putLong($v){
		$this->buffer .= Binary::writeLong($v);
	}

	protected function getInt(){
		return (\PHP_INT_SIZE === 8 ? \unpack("N", $this->get(4))[1] << 32 >> 32 : \unpack("N", $this->get(4))[1]);
	}

	protected function putInt($v){
		$this->buffer .= \pack("N", $v);
	}

	protected function getShort($signed = true){
		return $signed ? (\PHP_INT_SIZE === 8 ? \unpack("n", $this->get(2))[1] << 48 >> 48 : \unpack("n", $this->get(2))[1] << 16 >> 16) : \unpack("n", $this->get(2))[1];
	}

	protected function putShort($v){
		$this->buffer .= \pack("n", $v);
	}

	protected function getFloat(){
		return (\ENDIANNESS === 0 ? \unpack("f", $this->get(4))[1] : \unpack("f", \strrev($this->get(4)))[1]);
	}

	protected function putFloat($v){
		$this->buffer .= (\ENDIANNESS === 0 ? \pack("f", $v) : \strrev(\pack("f", $v)));
	}

	protected function getByte(){
		return \ord($this->buffer[$this->offset++]);
	}

	protected function putByte($v){
		$this->buffer .= \chr($v);
	}

	protected function getSlot(){
		$id = \unpack("n", $this->get(2))[1];
		$cnt = \ord($this->get(1));
		$meta = \unpack("n", $this->get(2))[1];
		return Item::get($id, $meta, $cnt);
	}

	protected function putSlot(Item $item){
		if($item === null or !($item instanceof Item)){
			$this->buffer .= \pack("n", 0);
			$this->buffer .= \chr(0);
			$this->buffer .= \pack("n", 0);
			return;
		}

		$this->buffer .= \pack("n", $item->getId());
		$this->buffer .= \chr($item->getCount());
		$this->buffer .= \pack("n", $item->getDamage() === null ? 0 : $item->getDamage());
	}

	protected function getString(){
		return $this->get(\unpack("n", $this->get(2))[1]);
	}

	protected function putString($v){
		$this->buffer .= \pack("n", \strlen($v));
		$this->buffer .= $v;
	}

	protected function feof(){
		return !isset($this->buffer[$this->offset]);
	}

	/**
	 * 0.8 entity metadata: 5-bit packed header (type << 5 | key) with
	 * LITTLE-endian short/int/float payload values, terminated by 0x7f.
	 */
	protected function putMetadata(array $data){
		$m = "";
		foreach($data as $bottom => $d){
			if(is_array($d) and isset($d["type"], $d["value"])){
				$type = (int) $d["type"];
				$value = $d["value"];
			}elseif(is_array($d) and \count($d) >= 2){
				$type = (int) $d[0];
				$value = $d[1];
			}else{
				continue;
			}

			$m .= \chr(($type << 5) | ((int) $bottom & 0x1F));
			switch($type){
				case 0:
					$m .= Binary::writeByte((int) $value);
					break;
				case 1:
					$m .= Binary::writeLShort((int) $value);
					break;
				case 2:
					$m .= Binary::writeLInt((int) $value);
					break;
				case 3:
					$m .= Binary::writeLFloat((float) $value);
					break;
				case 4:
					$m .= Binary::writeLShort(\strlen((string) $value)) . $value;
					break;
				case 5:
					$m .= Binary::writeLShort((int) $value[0]);
					$m .= Binary::writeByte((int) $value[1]);
					$m .= Binary::writeLShort((int) $value[2]);
					break;
				case 6:
					$m .= Binary::writeLInt((int) $value[0]);
					$m .= Binary::writeLInt((int) $value[1]);
					$m .= Binary::writeLInt((int) $value[2]);
					break;
			}
		}
		$m .= "\x7f";

		$this->buffer .= $m;
	}

	public function toCurrentPacket(){
		return null;
	}

	public function clean(){
		$this->buffer = null;
		$this->isEncoded = false;
		$this->offset = 0;
		return $this;
	}
}
