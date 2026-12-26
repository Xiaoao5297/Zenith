<?php
namespace pocketmine\command\defaults;

use pocketmine\command\CommandSender;
use pocketmine\utils\TextFormat;

class ExtractPharCommand extends VanillaCommand{
	private const OUTPUT_DIRECTORY = "Genisys";

	public function __construct($name){
		parent::__construct(
			$name,
			"Extracts the source code from a Phar file",
			"/extractphar <Phar file Name>"
		);
		$this->setPermission("pocketmine.command.extractphar");
	}

	public function execute(CommandSender $sender, $commandLabel, array $args){
		if(!$this->testPermission($sender)){
			return false;
		}

		if(count($args) === 0){
			$sender->sendMessage(TextFormat::RED . "Usage: " . $this->usageMessage);
			return true;
		}
		$pluginPath = $sender->getServer()->getPluginPath();
		$source = PluginCommandPath::resolve($pluginPath, $args[0], true);
		if($source === null or !is_file($source) or strcasecmp(pathinfo($source, PATHINFO_EXTENSION), "phar") !== 0){
			$sender->sendMessage(TextFormat::RED . "Choose a .phar file inside the plugin directory.");
			return false;
		}

		$root = rtrim(realpath($pluginPath), DIRECTORY_SEPARATOR);
		$output = $root . DIRECTORY_SEPARATOR . self::OUTPUT_DIRECTORY;
		if(!is_dir($output) and !@mkdir($output, 0755)){
			$sender->sendMessage(TextFormat::RED . "Could not create the extraction directory.");
			return false;
		}
		if(is_link($output) or realpath($output) !== $output){
			$sender->sendMessage(TextFormat::RED . "The extraction directory must not be redirected.");
			return false;
		}

		try{
			$phar = new \Phar($source);
			$files = [];
			$directories = [];
			$iterator = new \RecursiveIteratorIterator($phar, \RecursiveIteratorIterator::SELF_FIRST);
			$prefix = "phar://" . str_replace(DIRECTORY_SEPARATOR, "/", $source) . "/";
			foreach($iterator as $entry){
				$path = $entry->getPathname();
				$relative = substr($path, strlen($prefix));
				if(strpos($path, $prefix) !== 0 or $entry->isLink() or !self::isLocalArchiveName($relative)){
					throw new \RuntimeException("Unsupported path in the archive.");
				}
				if($entry->isDir()){
					$directories[] = $relative;
				}else{
					$files[] = $relative;
				}
			}

			$destination = $output . DIRECTORY_SEPARATOR . basename($source);
			// Fresh directory only: do not overwrite previous output or follow existing entries.
			if(!self::isLocalArchiveName(basename($source)) or !@mkdir($destination, 0755)){
				throw new \RuntimeException("Could not create a new destination; remove or rename previous output first.");
			}
			foreach($directories as $directory){
				if(!@mkdir($destination . DIRECTORY_SEPARATOR . $directory, 0755)){
					throw new \RuntimeException("Could not create a directory in the extraction destination.");
				}
			}
			if($files !== [] and !@$phar->extractTo($destination, $files, false)){
				throw new \RuntimeException("Extraction failed; the destination may contain partial output.");
			}
		}catch(\Exception $e){
			$sender->sendMessage(TextFormat::RED . "Could not extract Phar: " . $e->getMessage());
			return false;
		}
		$sender->sendMessage("Source Phar " . basename($source) . " has been extracted to $destination");
		return true;
	}

	private static function isLocalArchiveName(string $name) : bool{
		if(preg_match('/[\\\\:\x00-\x1f\x7f<>"|?*]/', $name)){
			return false;
		}
		foreach(explode('/', $name) as $part){
			if($part === "" or rtrim($part, " .") !== $part or preg_match('/\A(?:CON|CONIN\$|CONOUT\$|PRN|AUX|NUL|COM(?:[1-9]|¹|²|³)|LPT(?:[1-9]|¹|²|³)) *(?:\.|\z)/i', $part)){
				return false;
			}
		}
		return true;
	}
}
