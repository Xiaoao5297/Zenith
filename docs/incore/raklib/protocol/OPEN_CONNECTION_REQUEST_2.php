<?php

/*
 * ██╗███╗   ██╗ ██████╗ ██████╗ ██████╗ ███████╗
 * ██║████╗  ██║██╔════╝██╔═══██╗██╔══██╗██╔════╝
 * ██║██╔██╗ ██║██║     ██║   ██║██████╔╝█████╗
 * ██║██║╚██╗██║██║     ██║   ██║██╔══██╗██╔══╝
 * ██║██║ ╚████║╚██████╗╚██████╔╝██║  ██║███████╗
 * ╚═╝╚═╝  ╚═══╝ ╚═════╝ ╚═════╝ ╚═╝  ╚═╝╚══════╝
 *
 * This program is free software: you can redistribute it and/or modify
 * it under the terms of the GNU Lesser General Public License as published by
 * the Free Software Foundation, either version 3 of the License, or
 * (at your option) any later version.
 *
 * @Author: The_Bird, GoodCat456872
 *
 * @Links:
 *  > https://github.com/QwQ12222/InCore-II#incore-ii
 *  > https://gitcode.com/bad-cat-factory/InCore-II-InCore/tree/InCore-II
*/

namespace raklib\protocol;

use raklib\Binary;
use raklib\RakLib;


class OPEN_CONNECTION_REQUEST_2 extends Packet
{
    public static $ID = 0x07;

    public $clientID;
    public $serverAddress;
    public $serverPort;
    public $mtuSize;

    public function encode()
    {
        parent::encode();
        $this->buffer .= RakLib::MAGIC;
        $this->putAddress($this->serverAddress, $this->serverPort, 4);
        $this->buffer .= \pack("n", $this->mtuSize);
        $this->buffer .= Binary::writeLong($this->clientID);
    }

    public function decode()
    {
        parent::decode();
        $this->offset += 16; //Magic
        $this->getAddress($this->serverAddress, $this->serverPort);
        $this->mtuSize = \unpack("n", $this->get(2))[1];
        $this->clientID = Binary::readLong($this->get(8));
    }
}
