<?php

/**
 * 功能闭环测试：插件加载启用、命令注册分发、事件触发/取消、权限判定、
 * 任务调度与插件卸载清理。
 *
 * 全部走生产 PluginManager / PluginBase / FolderPluginLoader / SimpleCommandMap /
 * HandlerList / PermissibleBase / ServerScheduler 路径，仅用临时目录和轻量依赖桩，
 * 不启动真实服务器、线程或网络。
 */

use pocketmine\command\Command;
use pocketmine\command\CommandExecutor;
use pocketmine\command\CommandSender;
use pocketmine\command\PluginCommand;
use pocketmine\command\PluginIdentifiableCommand;
use pocketmine\command\SimpleCommandMap;
use pocketmine\event\Cancellable;
use pocketmine\event\Event;
use pocketmine\event\EventPriority;
use pocketmine\event\HandlerList;
use pocketmine\event\Listener;
use pocketmine\event\TextContainer;
use pocketmine\event\Timings;
use pocketmine\event\TimingsHandler;
use pocketmine\event\plugin\PluginDisableEvent;
use pocketmine\event\plugin\PluginEnableEvent;
use pocketmine\lang\BaseLang;
use pocketmine\permission\Permission;
use pocketmine\permission\PermissionAttachment;
use pocketmine\permission\PermissionRemovedExecutor;
use pocketmine\permission\PermissibleBase;
use pocketmine\plugin\FolderPluginLoader;
use pocketmine\plugin\MethodEventExecutor;
use pocketmine\plugin\Plugin;
use pocketmine\plugin\PluginBase;
use pocketmine\plugin\PluginDescription;
use pocketmine\plugin\PluginManager;
use pocketmine\plugin\RegisteredListener;
use pocketmine\scheduler\CallbackTask;
use pocketmine\scheduler\PluginTask;
use pocketmine\scheduler\ServerScheduler;
use pocketmine\scheduler\Task;
use pocketmine\Server;
use pocketmine\utils\MainLogger;
use pocketmine\utils\PluginException;
use pocketmine\utils\ReversePriorityQueue;

$functionalPluginLifecycleRoot = dirname(__DIR__) . "/src/";
foreach([
	"spl/ThreadCompat.php", "spl/InvalidStateException.php", "spl/LogLevel.php", "spl/Logger.php",
	"spl/LoggerAttachment.php", "spl/AttachableLogger.php", "spl/ThreadedLogger.php",
	"spl/ThreadedLoggerAttachment.php", "spl/AttachableThreadedLogger.php",
	"pocketmine/utils/Utils.php", "pocketmine/utils/Config.php", "pocketmine/utils/ServerException.php",
	"pocketmine/utils/PluginException.php", "pocketmine/utils/TextFormat.php",
	"pocketmine/utils/ReversePriorityQueue.php", "pocketmine/utils/MainLogger.php",
	"pocketmine/event/TextContainer.php", "pocketmine/event/TranslationContainer.php",
	"pocketmine/event/Cancellable.php", "pocketmine/event/Listener.php",
	"pocketmine/event/EventPriority.php", "pocketmine/event/Event.php",
	"pocketmine/event/HandlerList.php", "pocketmine/event/TimingsHandler.php",
	"pocketmine/event/Timings.php", "pocketmine/lang/BaseLang.php",
	"pocketmine/permission/ServerOperator.php", "pocketmine/permission/Permissible.php",
	"pocketmine/permission/PermissionRemovedExecutor.php", "pocketmine/permission/PermissionAttachment.php",
	"pocketmine/permission/PermissionAttachmentInfo.php", "pocketmine/permission/Permission.php",
	"pocketmine/permission/PermissibleBase.php",
	"pocketmine/command/CommandExecutor.php", "pocketmine/command/CommandSender.php",
	"pocketmine/command/Command.php", "pocketmine/command/CommandMap.php",
	"pocketmine/command/PluginIdentifiableCommand.php", "pocketmine/command/PluginCommand.php",
	"pocketmine/command/SimpleCommandMap.php", "pocketmine/command/defaults/VanillaCommand.php",
	"pocketmine/command/defaults/TimingsCommand.php",
	"pocketmine/plugin/Plugin.php", "pocketmine/plugin/PluginLoadOrder.php",
	"pocketmine/plugin/PluginLoader.php", "pocketmine/plugin/PluginDescription.php",
	"pocketmine/plugin/PluginLogger.php", "pocketmine/plugin/PluginBase.php",
	"pocketmine/plugin/EventExecutor.php", "pocketmine/plugin/MethodEventExecutor.php",
	"pocketmine/plugin/RegisteredListener.php", "pocketmine/plugin/FolderPluginLoader.php",
	"pocketmine/plugin/PluginManager.php",
	"pocketmine/event/plugin/PluginEvent.php", "pocketmine/event/plugin/PluginEnableEvent.php",
	"pocketmine/event/plugin/PluginDisableEvent.php",
	"pocketmine/scheduler/Task.php", "pocketmine/scheduler/PluginTask.php",
	"pocketmine/scheduler/CallbackTask.php", "pocketmine/scheduler/TaskHandler.php",
	"pocketmine/scheduler/ServerScheduler.php", "pocketmine/Server.php"
] as $functionalPluginLifecycleSource){
	require_once $functionalPluginLifecycleRoot . $functionalPluginLifecycleSource;
}
unset($functionalPluginLifecycleSource, $functionalPluginLifecycleRoot);

/**
 * 轻量日志桩：既作为 Server logger，也临时挂到 MainLogger::$logger。
 */
class FunctionalPluginLifecycleLogger{

	/** @var string[] */
	public $messages = [];

	public function emergency($message){ $this->log("emergency", $message); }
	public function alert($message){ $this->log("alert", $message); }
	public function critical($message){ $this->log("critical", $message); }
	public function error($message){ $this->log("error", $message); }
	public function warning($message){ $this->log("warning", $message); }
	public function notice($message){ $this->log("notice", $message); }
	public function info($message){ $this->log("info", $message); }
	public function debug($message){ $this->log("debug", $message); }

	public function log($level, $message){
		$this->messages[] = $level . ": " . (string) $message;
	}

	public function logException(\Throwable $e, $trace = null){
		$this->log("exception", get_class($e) . ": " . $e->getMessage());
	}

	public function has($needle){
		foreach($this->messages as $message){
			if(strpos($message, $needle) !== false){
				return true;
			}
		}
		return false;
	}

	public function clear(){
		$this->messages = [];
	}
}

class FunctionalPluginLifecycleLoaderStub{

	/** @var string[] */
	public $paths = [];

	public function addPath($path, $prepend = false){
		$this->paths[] = $path;
	}
}

class FunctionalPluginLifecycleMetadataStore{

	/** @var string[] */
	public $removed = [];

	public function removeAll(Plugin $plugin){
		$this->removed[] = $plugin->getName();
	}
}

class FunctionalPluginLifecycleLevelStub{

	/** @var FunctionalPluginLifecycleMetadataStore */
	public $blockMetadata;

	public function __construct(FunctionalPluginLifecycleMetadataStore $blockMetadata){
		$this->blockMetadata = $blockMetadata;
	}

	public function getBlockMetadata(){
		return $this->blockMetadata;
	}
}

class FunctionalPluginLifecycleAsyncPoolStub{

	/** @var int */
	public $collectCalls = 0;

	/** @var bool */
	public $removed = false;

	/** @var string[] */
	public $waitPaths = [];

	public function collectTasks(){
		++$this->collectCalls;
	}

	public function removeTasks(){
		$this->removed = true;
	}

	public function waitForFileWrites($path){
		$this->waitPaths[] = $path;
	}

	public function recordFileWriteResult($path, $error){
	}
}

/**
 * 只覆盖功能测试需要的 Server 方法，不调用 Server::__construct()。
 */
class FunctionalPluginLifecycleServer extends Server{

	/** @var FunctionalPluginLifecycleLogger */
	public $logger;

	/** @var BaseLang */
	public $language;

	/** @var FunctionalPluginLifecycleLoaderStub */
	public $loader;

	/** @var PluginManager */
	public $manager;

	/** @var SimpleCommandMap */
	public $commandMap;

	/** @var ServerScheduler */
	public $scheduler;

	/** @var string */
	public $pluginsDir = "";

	/** @var FunctionalPluginLifecycleMetadataStore */
	public $playerMetadata;

	/** @var FunctionalPluginLifecycleMetadataStore */
	public $entityMetadata;

	/** @var FunctionalPluginLifecycleMetadataStore */
	public $levelMetadata;

	/** @var FunctionalPluginLifecycleLevelStub[] */
	public $levels = [];

	public function __construct(){
	}

	public function getLogger(){
		return $this->logger;
	}

	public function getLanguage(){
		return $this->language;
	}

	public function getLoader(){
		return $this->loader;
	}

	public function getPluginManager(){
		return $this->manager;
	}

	public function getScheduler(){
		return $this->scheduler;
	}

	public function getCommandMap(){
		return $this->commandMap;
	}

	public function getPluginPath(){
		return $this->pluginsDir;
	}

	public function getApiVersion(){
		return "2.0.0";
	}

	public function getGeniApiVersion(){
		return "1.7.3";
	}

	public function getProperty($variable, $defaultValue = null){
		return $defaultValue;
	}

	public function getPlayerMetadata(){
		return $this->playerMetadata;
	}

	public function getEntityMetadata(){
		return $this->entityMetadata;
	}

	public function getLevelMetadata(){
		return $this->levelMetadata;
	}

	public function getLevels(){
		return $this->levels;
	}

	public function getDefaultLevel(){
		return null;
	}

	public function getOnlinePlayers(){
		return [];
	}

	public function getPluginCommand($name){
		if(($command = $this->commandMap->getCommand($name)) instanceof PluginIdentifiableCommand){
			return $command;
		}
		return null;
	}
}

/**
 * 真实 CommandSender + PermissibleBase 组合，用于权限和命令授权测试。
 */
class FunctionalPluginLifecycleSender implements CommandSender{

	/** @var FunctionalPluginLifecycleServer */
	private $server;

	/** @var string */
	private $name;

	/** @var bool */
	private $op = false;

	/** @var PermissibleBase */
	private $perm;

	/** @var string[] */
	public $messages = [];

	public function __construct(FunctionalPluginLifecycleServer $server, string $name){
		$this->server = $server;
		$this->name = $name;
		$this->perm = new PermissibleBase($this);
	}

	public function isPermissionSet($name){
		return $this->perm->isPermissionSet($name);
	}

	public function hasPermission($name){
		return $this->perm->hasPermission($name);
	}

	public function addAttachment(Plugin $plugin, $name = null, $value = null){
		return $this->perm->addAttachment($plugin, $name, $value);
	}

	public function removeAttachment(PermissionAttachment $attachment){
		$this->perm->removeAttachment($attachment);
	}

	public function recalculatePermissions(){
		$this->perm->recalculatePermissions();
	}

	public function getEffectivePermissions(){
		return $this->perm->getEffectivePermissions();
	}

	public function sendMessage($message){
		if($message instanceof TextContainer){
			$this->messages[] = $this->server->getLanguage()->translate($message);
		}else{
			$this->messages[] = $this->server->getLanguage()->translateString((string) $message);
		}
	}

	public function getServer(){
		return $this->server;
	}

	public function getName(){
		return $this->name;
	}

	public function isOp(){
		return $this->op;
	}

	public function setOp($value){
		$this->op = (bool) $value;
	}
}

class FunctionalPluginLifecycleCommandExecutor implements CommandExecutor{

	/** @var array[] */
	public $calls = [];

	/** @var bool */
	public $returnValue = true;

	public function onCommand(CommandSender $sender, Command $command, $label, array $args){
		$this->calls[] = [$sender->getName(), $command->getName(), $label, $args];
		return $this->returnValue;
	}
}

/**
 * 通过真实 FolderPluginLoader 从临时插件目录加载的主类。
 * 启用时注册自身事件监听器并给 fcmd 命令设置独立执行器。
 */
class FunctionalPluginLifecyclePlugin extends PluginBase implements Listener{

	/** @var int */
	public $loadCalls = 0;

	/** @var int */
	public $enableCalls = 0;

	/** @var int */
	public $disableCalls = 0;

	/** @var string[] */
	public $enableEvents = [];

	/** @var string[] */
	public $disableEvents = [];

	/** @var array[] */
	public $rawCalls = [];

	/** @var FunctionalPluginLifecycleCommandExecutor */
	public $executor;

	public function __construct(){
		$this->executor = new FunctionalPluginLifecycleCommandExecutor();
	}

	public function onLoad(){
		++$this->loadCalls;
	}

	public function onEnable(){
		++$this->enableCalls;
		$this->getServer()->getPluginManager()->registerEvents($this, $this);
		$command = $this->getCommand("fcmd");
		if($command instanceof PluginCommand){
			$command->setExecutor($this->executor);
		}
	}

	public function onDisable(){
		++$this->disableCalls;
	}

	public function onCommand(CommandSender $sender, Command $command, $label, array $args){
		$this->rawCalls[] = [$sender->getName(), $command->getName(), $label, $args];
		return true;
	}

	/**
	 * @priority MONITOR
	 */
	public function onFunctionalPluginEnable(PluginEnableEvent $event){
		$this->enableEvents[] = $event->getPlugin()->getName();
	}

	/**
	 * @priority MONITOR
	 */
	public function onFunctionalPluginDisable(PluginDisableEvent $event){
		$this->disableEvents[] = $event->getPlugin()->getName();
	}
}

class FunctionalPluginLifecycleEvent extends Event implements Cancellable{

	/** @var HandlerList */
	public static $handlerList = null;

	/** @var bool */
	public $shouldCancel = true;

	/** @var int */
	public $value = 0;
}

abstract class FunctionalPluginLifecycleAbstractEvent extends Event{

	/** @var HandlerList */
	public static $handlerList = null;
}

class FunctionalPluginLifecycleNoHandlerEvent extends Event{
}

class FunctionalPluginLifecycleListener implements Listener{

	/** @var string[] */
	public $calls = [];

	/**
	 * @priority LOWEST
	 */
	public function onLowest(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "lowest";
		$event->value = 1;
		if($event->shouldCancel){
			$event->setCancelled(true);
		}
	}

	/**
	 * @priority LOW
	 * @ignoreCancelled true
	 */
	public function onLowIgnored(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "low-ignored";
	}

	/**
	 * @priority HIGH
	 */
	public function onHigh(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "high:" . ($event->isCancelled() ? "cancelled" : "active");
	}

	/**
	 * @priority HIGHEST
	 * @ignoreCancelled true
	 */
	public function onHighestIgnored(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "highest-ignored";
	}

	/**
	 * @priority MONITOR
	 */
	public function onMonitor(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "monitor:" . ($event->isCancelled() ? "cancelled" : "active");
	}
}

class FunctionalPluginLifecycleTempListener implements Listener{

	/** @var string[] */
	public $calls = [];

	public function onEvent(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "temp";
	}
}

class FunctionalPluginLifecycleThrowingListener implements Listener{

	/** @var string[] */
	public $calls = [];

	/**
	 * @priority LOW
	 */
	public function onEvent(FunctionalPluginLifecycleEvent $event){
		$this->calls[] = "throwing";
		throw new \RuntimeException("listener boom");
	}
}

class FunctionalPluginLifecycleRemovalExecutor implements PermissionRemovedExecutor{

	/** @var PermissionAttachment[] */
	public $removed = [];

	public function attachmentRemoved(PermissionAttachment $attachment){
		$this->removed[] = $attachment;
	}
}

class FunctionalPluginLifecycleRecordCommand extends Command{

	/** @var array[] */
	public $calls = [];

	public function execute(CommandSender $sender, $commandLabel, array $args){
		$this->calls[] = [$commandLabel, $args];
		return true;
	}
}

class FunctionalPluginLifecycleThrowingCommand extends Command{

	public function execute(CommandSender $sender, $commandLabel, array $args){
		throw new \RuntimeException("command boom");
	}
}

class FunctionalPluginLifecycleTaskLog{

	/** @var string[] */
	public $entries = [];
}

class FunctionalPluginLifecycleRecordTask extends Task{

	/** @var string */
	private $label;

	/** @var FunctionalPluginLifecycleTaskLog */
	private $log;

	/** @var int */
	public $runs = 0;

	/** @var int */
	public $cancelled = 0;

	public function __construct(string $label, FunctionalPluginLifecycleTaskLog $log){
		$this->label = $label;
		$this->log = $log;
	}

	public function onRun($currentTick){
		++$this->runs;
		$this->log->entries[] = $this->label . "@" . $currentTick;
	}

	public function onCancel(){
		++$this->cancelled;
	}
}

class FunctionalPluginLifecyclePluginTask extends PluginTask{

	/** @var FunctionalPluginLifecycleTaskLog */
	private $log;

	/** @var int */
	public $runs = 0;

	/** @var int */
	public $cancelled = 0;

	/** @var int[] */
	public $runTicks = [];

	public function __construct(Plugin $owner, FunctionalPluginLifecycleTaskLog $log){
		parent::__construct($owner);
		$this->log = $log;
	}

	public function onRun($currentTick){
		++$this->runs;
		$this->runTicks[] = $currentTick;
		$this->log->entries[] = "plugin@" . $currentTick;
	}

	public function onCancel(){
		++$this->cancelled;
	}
}

class FunctionalPluginLifecycleThrowingTask extends Task{

	/** @var FunctionalPluginLifecycleTaskLog */
	private $log;

	/** @var int */
	public $runs = 0;

	public function __construct(FunctionalPluginLifecycleTaskLog $log){
		$this->log = $log;
	}

	public function onRun($currentTick){
		++$this->runs;
		$this->log->entries[] = "throwing@" . $currentTick;
		throw new \RuntimeException("task boom");
	}
}

class FunctionalPluginLifecycleCallbackReceiver{

	/** @var array[] */
	public $calls = [];

	public function onCallback($value, $task){
		$this->calls[] = [
			$value,
			get_class($task),
			$task instanceof CallbackTask ? $task->getTaskId() : -1
		];
	}
}

class FunctionalPluginLifecycleTest{

	/**
	 * @return array
	 */
	public static function run() : array{
		Timings::init();

		$root = sys_get_temp_dir() . "/zenith-functional-plugin-" . getmypid() . "-" . uniqid();
		$pluginsDir = $root . "/plugins/";
		$sourceDir = $pluginsDir . "FunctionalLifecycleSource/";
		mkdir($sourceDir . "src", 0700, true);
		mkdir($sourceDir . "resources", 0700, true);
		file_put_contents($sourceDir . "plugin.yml", implode("\n", [
			"name: FunctionalLifecycle",
			"main: FunctionalPluginLifecyclePlugin",
			"version: 1.0.0",
			"api: 2.0.0",
			"geniapi: 1.7.3",
			"description: Functional lifecycle fixture",
			"author: ZenithTests",
			"commands:",
			"  fcmd:",
			"    description: Functional test command",
			"    usage: /fcmd <arg>",
			"    aliases:",
			"      - falias",
			"    permission: funclifecycle.cmd",
			"    permission-message: \"No permission for <permission>\"",
			"  fraw:",
			"    description: Raw plugin command",
			"    usage: /fraw <args>",
			"permissions:",
			"  funclifecycle.cmd:",
			"    description: Allows functional test command",
			"    default: op",
			""
		]));
		file_put_contents($sourceDir . "resources/config.yml", "greeting: hello\nlimit: 5\n");

		$logger = new FunctionalPluginLifecycleLogger();
		$server = new FunctionalPluginLifecycleServer();
		$server->logger = $logger;
		$server->language = new BaseLang("eng", dirname(__DIR__) . "/src/pocketmine/lang/locale/");
		$server->loader = new FunctionalPluginLifecycleLoaderStub();
		$server->pluginsDir = $pluginsDir;
		$server->playerMetadata = new FunctionalPluginLifecycleMetadataStore();
		$server->entityMetadata = new FunctionalPluginLifecycleMetadataStore();
		$server->levelMetadata = new FunctionalPluginLifecycleMetadataStore();
		$server->levels = [new FunctionalPluginLifecycleLevelStub(new FunctionalPluginLifecycleMetadataStore())];
		$commandMap = (new \ReflectionClass(SimpleCommandMap::class))->newInstanceWithoutConstructor();
		self::setProperty($commandMap, SimpleCommandMap::class, "server", $server);
		$server->commandMap = $commandMap;
		$scheduler = self::newScheduler();
		$server->scheduler = $scheduler;
		$manager = new PluginManager($server, $commandMap);
		$server->manager = $manager;
		$manager->registerInterface(FolderPluginLoader::class);

		$serverProperty = new \ReflectionProperty(Server::class, "instance");
		$serverProperty->setAccessible(true);
		$previousServer = $serverProperty->getValue();

		$previousMainLogger = MainLogger::$logger;
		$previousAllListsProperty = new \ReflectionProperty(HandlerList::class, "allLists");
		$previousAllListsProperty->setAccessible(true);
		$previousAllLists = $previousAllListsProperty->getValue();
		$previousEnableHandlers = PluginEnableEvent::$handlerList;
		$previousDisableHandlers = PluginDisableEvent::$handlerList;
		$previousEventHandlers = FunctionalPluginLifecycleEvent::$handlerList;
		$previousUseTimings = PluginManager::$useTimings;
		$previousDefaultPermission = Permission::$DEFAULT_PERMISSION;
		$previousTaskTimings = Timings::$pluginTaskTimingMap;

		$serverProperty->setValue(null, $server);
		MainLogger::$logger = $logger;
		PluginManager::$useTimings = false;

		try{
			$loaded = $manager->loadPlugins($pluginsDir);
			$plugin = $manager->getPlugin("FunctionalLifecycle");
			$context = [
				"root" => $root,
				"pluginsDir" => $pluginsDir,
				"sourceDir" => $sourceDir,
				"logger" => $logger,
				"server" => $server,
				"commandMap" => $commandMap,
				"scheduler" => $scheduler,
				"manager" => $manager,
				"plugin" => $plugin,
				"loaded" => $loaded
			];

			$results = [];
			$results = array_merge($results, self::testPluginLoad($context));
			$results = array_merge($results, self::testPluginEnable($context));
			$results = array_merge($results, self::testPluginConfig($context));
			$results = array_merge($results, self::testDuplicateLoad($context));
			$results = array_merge($results, self::testCommands($context));
			$results = array_merge($results, self::testEvents($context));
			$results = array_merge($results, self::testPermissions($context));
			$results = array_merge($results, self::testGenericScheduler($context));
			$results = array_merge($results, self::testPluginUnloadAndClear($context));

			return $results;
		}finally{
			$serverProperty->setValue(null, $previousServer);
			MainLogger::$logger = $previousMainLogger;
			$previousAllListsProperty->setValue(null, $previousAllLists);
			PluginEnableEvent::$handlerList = $previousEnableHandlers;
			PluginDisableEvent::$handlerList = $previousDisableHandlers;
			FunctionalPluginLifecycleEvent::$handlerList = $previousEventHandlers;
			PluginManager::$useTimings = $previousUseTimings;
			Permission::$DEFAULT_PERMISSION = $previousDefaultPermission;
			Timings::$pluginTaskTimingMap = $previousTaskTimings;
			self::removeDirectory($root);
		}
	}

	private static function testPluginLoad(array $context) : array{
		$plugin = $context["plugin"];
		$manager = $context["manager"];
		$map = $context["commandMap"];
		$loaded = $context["loaded"];
		$dataFolder = $context["pluginsDir"] . "FunctionalLifecycle/";

		$command = $map->getCommand("fcmd");
		$alias = $map->getCommand("falias");
		$prefixed = $map->getCommand("functionallifecycle:fcmd");
		$ok = count($loaded) === 1
			&& isset($loaded["FunctionalLifecycle"])
			&& $plugin instanceof FunctionalPluginLifecyclePlugin
			&& $manager->getPlugin("FunctionalLifecycle") === $plugin
			&& $plugin->isInitialized()
			&& !$plugin->isEnabled()
			&& $plugin->loadCalls === 1
			&& $plugin->enableCalls === 0
			&& $plugin->getDataFolder() === $dataFolder
			&& $plugin->getDescription()->getFullName() === "FunctionalLifecycle v1.0.0";

		$commandOk = $command instanceof PluginCommand
			&& $command->getPlugin() === $plugin
			&& $command->getName() === "fcmd"
			&& $alias === $command
			&& $prefixed === $command
			&& $command->getAliases() === ["falias"];
		$loaderOk = in_array($context["pluginsDir"] . "FunctionalLifecycleSource/src", $context["server"]->loader->paths, true);
		$results = [];
		$results[] = [
			"plugin_load_initializes_state",
			$ok && $commandOk && $loaderOk,
			"loaded=1, disabled before enable, dataFolder=" . $plugin->getDataFolder() . ", commands/aliases registered"
		];
		return $results;
	}

	private static function testPluginEnable(array $context) : array{
		$plugin = $context["plugin"];
		$manager = $context["manager"];
		$results = [];

		$manager->enablePlugin($plugin);
		$permission = $manager->getPermission("funclifecycle.cmd");
		$ok = $plugin->isEnabled()
			&& $manager->isPluginEnabled($plugin)
			&& $plugin->enableCalls === 1
			&& $plugin->enableEvents === ["FunctionalLifecycle"]
			&& $permission instanceof Permission
			&& $permission->getDefault() === Permission::DEFAULT_OP;
		$results[] = [
			"plugin_enable_hooks_and_events",
			$ok,
			"onEnable=1, PluginEnableEvent delivered, permission registered"
		];

		$permissionCount = count($manager->getPermissions());
		$manager->enablePlugin($plugin);
		$results[] = [
			"plugin_enable_idempotent",
			$plugin->enableCalls === 1
				&& count($plugin->enableEvents) === 1
				&& count($manager->getPermissions()) === $permissionCount,
			"second enablePlugin call does not re-run onEnable or duplicate permissions"
		];
		return $results;
	}

	private static function testPluginConfig(array $context) : array{
		$plugin = $context["plugin"];
		$dataFolder = $plugin->getDataFolder();
		$existedBefore = is_dir($dataFolder);
		$config = $plugin->getConfig();
		$defaultsOk = $config->get("greeting") === "hello" && $config->get("limit") === 5;
		$created = is_dir($dataFolder) && is_file($dataFolder . "config.yml");
		$config->set("greeting", "updated");
		$plugin->saveConfig();
		$savedPath = $dataFolder . "config.yml";
		$saved = is_file($savedPath) && strpos((string) file_get_contents($savedPath), "greeting: updated") !== false;
		$plugin->reloadConfig();
		$reloaded = $plugin->getConfig()->get("greeting") === "updated" && $plugin->getConfig()->get("limit") === 5;
		return [[
			"plugin_data_folder_and_config_round_trip",
			!$existedBefore && $defaultsOk && $created && $saved && $reloaded,
			"data folder created, resource defaults applied, saved config survives reload"
		]];
	}

	private static function testDuplicateLoad(array $context) : array{
		$plugin = $context["plugin"];
		$context["logger"]->clear();
		$again = $context["manager"]->loadPlugins($context["pluginsDir"]);
		$ok = $again === []
			&& $context["manager"]->getPlugin("FunctionalLifecycle") === $plugin
			&& $plugin->loadCalls === 1
			&& $context["logger"]->has("plugin exists");
		return [[
			"plugin_duplicate_load_rejected",
			$ok,
			"second loadPlugins returns [], existing instance preserved and duplicate logged"
		]];
	}

	private static function testCommands(array $context) : array{
		$server = $context["server"];
		$plugin = $context["plugin"];
		$map = $context["commandMap"];
		$executor = $plugin->executor;
		$results = [];

		$denied = new FunctionalPluginLifecycleSender($server, "Alex");
		$command = $map->getCommand("fcmd");
		$before = count($executor->calls);
		$dispatched = $map->dispatch($denied, "fcmd probe");
		$direct = $command instanceof PluginCommand ? $command->execute($denied, "fcmd", ["probe"]) : null;
		$lastMessage = $denied->messages === [] ? "" : end($denied->messages);
		$results[] = [
			"command_permission_denied",
			$dispatched === true
				&& $direct === false
				&& count($executor->calls) === $before
				&& $lastMessage === "No permission for funclifecycle.cmd",
			"non-op sender denied before executor; message=" . $lastMessage
		];

		$sender = new FunctionalPluginLifecycleSender($server, "Granted");
		$attachment = $sender->addAttachment($plugin, "funclifecycle.cmd", true);
		$before = count($executor->calls);
		$dispatched = $map->dispatch($sender, "falias one two");
		$lastCall = $executor->calls === [] ? null : end($executor->calls);
		$results[] = [
			"command_alias_dispatch_arguments",
			$dispatched === true
				&& $attachment instanceof PermissionAttachment
				&& count($executor->calls) === $before + 1
				&& $lastCall === ["Granted", "fcmd", "falias", ["one", "two"]],
			"alias resolves to plugin command and passes label/args to executor"
		];

		$executor->returnValue = false;
		$sender->messages = [];
		$before = count($executor->calls);
		$dispatched = $map->dispatch($sender, "fcmd");
		$usage = $sender->messages === [] ? "" : end($sender->messages);
		$executor->returnValue = true;
		$results[] = [
			"command_executor_failure_prints_usage",
			$dispatched === true
				&& count($executor->calls) === $before + 1
				&& strpos($usage, "Usage: /fcmd <arg>") !== false,
			"false executor result produces usage output: " . $usage
		];

		$rawSender = new FunctionalPluginLifecycleSender($server, "Bob");
		$before = count($plugin->rawCalls);
		$dispatched = $map->dispatch($rawSender, "fraw alpha beta");
		$lastRaw = $plugin->rawCalls === [] ? null : end($plugin->rawCalls);
		$results[] = [
			"command_default_plugin_executor",
			$dispatched === true
				&& count($plugin->rawCalls) === $before + 1
				&& $lastRaw === ["Bob", "fraw", "fraw", ["alpha", "beta"]],
			"PluginCommand falls back to PluginBase::onCommand"
		];

		$unknown = $map->dispatch($rawSender, "functional_missing_command arg");
		$results[] = [
			"command_unknown_returns_false",
			$unknown === false,
			"unknown label returns false"
		];

		$duplicate = new FunctionalPluginLifecycleRecordCommand("fcmd");
		$registered = $map->register("other", $duplicate);
		$before = count($executor->calls);
		$plainTarget = $map->dispatch($sender, "fcmd tag");
		$prefixedTarget = $map->dispatch($sender, "other:fcmd alt");
		$plainCall = $executor->calls === [] ? null : end($executor->calls);
		$dupCall = $duplicate->calls === [] ? null : end($duplicate->calls);
		$results[] = [
			"command_duplicate_registration_first_wins",
			$registered === false
				&& $map->getCommand("fcmd") === $command
				&& $map->getCommand("other:fcmd") === $duplicate
				&& $duplicate->isRegistered()
				&& $duplicate->getLabel() === "other:fcmd"
				&& $plainTarget === true && $prefixedTarget === true
				&& count($executor->calls) === $before + 1
				&& $plainCall === ["Granted", "fcmd", "fcmd", ["tag"]]
				&& $dupCall === ["other:fcmd", ["alt"]],
			"duplicate plain label returns false; prefixed fallback keeps both commands dispatchable"
		];

		$throwing = new FunctionalPluginLifecycleThrowingCommand("fboom");
		$map->register("other", $throwing);
		$context["logger"]->clear();
		$rawSender->messages = [];
		$dispatched = $map->dispatch($rawSender, "fboom x");
		$errorMessage = $rawSender->messages === [] ? "" : end($rawSender->messages);
		$results[] = [
			"command_exception_contained",
			$dispatched === true
				&& strpos($errorMessage, "unknown error occurred") !== false
				&& $context["logger"]->has("command boom"),
			"exception is caught by command map and logged"
		];
		return $results;
	}

	private static function testEvents(array $context) : array{
		$server = $context["server"];
		$plugin = $context["plugin"];
		$manager = $context["manager"];
		$listener = new FunctionalPluginLifecycleListener();
		$manager->registerEvents($listener, $plugin);
		$results = [];

		$event = new FunctionalPluginLifecycleEvent();
		$manager->callEvent($event);
		$handlers = $event->getHandlers();
		$results[] = [
			"event_priority_cancel_and_ignore_cancelled",
			$event->isCancelled()
				&& $event->value === 1
				&& $listener->calls === ["lowest", "high:cancelled", "monitor:cancelled"]
				&& count($handlers->getRegisteredListeners($plugin)) === 5,
			"LOWEST cancels; LOW/HIGHEST ignoreCancelled skip; HIGH and MONITOR still run"
		];

		$listener->calls = [];
		$uncancelled = new FunctionalPluginLifecycleEvent();
		$uncancelled->shouldCancel = false;
		$manager->callEvent($uncancelled);
		$results[] = [
			"event_uncancelled_runs_all_priorities",
			!$uncancelled->isCancelled()
				&& $uncancelled->value === 1
				&& $listener->calls === ["lowest", "low-ignored", "high:active", "highest-ignored", "monitor:active"],
			"priority order LOWEST -> LOW -> HIGH -> HIGHEST -> MONITOR"
		];

		$temp = new FunctionalPluginLifecycleTempListener();
		$manager->registerEvents($temp, $plugin);
		$listener->calls = [];
		$manager->callEvent(new FunctionalPluginLifecycleEvent());
		$tempRegistered = $temp->calls === ["temp"] && count($handlers->getRegisteredListeners($plugin)) === 6;
		$handlers->unregister($temp);
		$temp->calls = [];
		$listener->calls = [];
		$manager->callEvent(new FunctionalPluginLifecycleEvent());
		$results[] = [
			"event_listener_unregister",
			$tempRegistered
				&& $temp->calls === []
				&& $listener->calls === ["lowest", "high:cancelled", "monitor:cancelled"]
				&& count($handlers->getRegisteredListeners($plugin)) === 5,
			"HandlerList::unregister(listener) removes only that listener"
		];

		$disabled = self::makeInMemoryPlugin($server, "LifecycleDisabledEvents");
		$errors = [];
		$errors["events_disabled_plugin"] = self::pluginExceptionMessage(function() use ($manager, $listener, $disabled){
			$manager->registerEvents($listener, $disabled);
		});
		$errors["event_not_event"] = self::pluginExceptionMessage(function() use ($manager, $listener, $plugin){
			$manager->registerEvent("stdClass", $listener, EventPriority::NORMAL, new MethodEventExecutor("onHigh"), $plugin, false);
		});
		$errors["event_abstract"] = self::pluginExceptionMessage(function() use ($manager, $listener, $plugin){
			$manager->registerEvent(FunctionalPluginLifecycleAbstractEvent::class, $listener, EventPriority::NORMAL, new MethodEventExecutor("onHigh"), $plugin, false);
		});
		$errors["event_no_handler_list"] = self::pluginExceptionMessage(function() use ($manager, $listener, $plugin){
			$manager->registerEvent(FunctionalPluginLifecycleNoHandlerEvent::class, $listener, EventPriority::NORMAL, new MethodEventExecutor("onHigh"), $plugin, false);
		});
		$errors["event_disabled_plugin_register"] = self::pluginExceptionMessage(function() use ($manager, $listener, $disabled){
			$manager->registerEvent(FunctionalPluginLifecycleEvent::class, $listener, EventPriority::NORMAL, new MethodEventExecutor("onHigh"), $disabled, false);
		});
		$localList = new HandlerList();
		$registered = new RegisteredListener($temp, new MethodEventExecutor("onEvent"), EventPriority::NORMAL, $plugin, false, new TimingsHandler("functional-dup"));
		$localList->register($registered);
		$duplicateError = "";
		try{
			$localList->register($registered);
		}catch(\Throwable $e){
			$duplicateError = $e->getMessage();
		}
		$results[] = [
			"event_registration_error_paths",
			strpos($errors["events_disabled_plugin"], "while not enabled") !== false
				&& strpos($errors["event_not_event"], "is not an Event") !== false
				&& strpos($errors["event_abstract"], "is an abstract Event") !== false
				&& strpos($errors["event_no_handler_list"], "does not have a handler list") !== false
				&& strpos($errors["event_disabled_plugin_register"], "while not enabled") !== false
				&& strpos($duplicateError, "already registered") !== false
				&& count($localList->getRegisteredListeners()) === 1,
			"disabled plugin, invalid/non-event/abstract/no-handler classes and duplicate registration rejected"
		];

		$throwing = new FunctionalPluginLifecycleThrowingListener();
		$manager->registerEvents($throwing, $plugin);
		$listener->calls = [];
		$context["logger"]->clear();
		$manager->callEvent(new FunctionalPluginLifecycleEvent());
		$results[] = [
			"event_listener_exception_isolated",
			$throwing->calls === ["throwing"]
				&& $listener->calls === ["lowest", "high:cancelled", "monitor:cancelled"]
				&& $context["logger"]->has("listener boom"),
			"throwing listener is logged; later listeners for the same event still run"
		];
		$handlers->unregister($throwing);
		return $results;
	}

	private static function testPermissions(array $context) : array{
		$server = $context["server"];
		$plugin = $context["plugin"];
		$manager = $context["manager"];
		$results = [];

		$manager->addPermission(new Permission("funclifecycle.perm.true", "", Permission::DEFAULT_TRUE));
		$manager->addPermission(new Permission("funclifecycle.perm.op", "", Permission::DEFAULT_OP));
		$manager->addPermission(new Permission("funclifecycle.perm.notop", "", Permission::DEFAULT_NOT_OP));
		$manager->addPermission(new Permission("funclifecycle.perm.false", "", Permission::DEFAULT_FALSE));
		$sender = new FunctionalPluginLifecycleSender($server, "PermNonOp");
		$sender->recalculatePermissions();
		$nonOpOk = !$sender->isOp()
			&& $sender->hasPermission("funclifecycle.perm.true")
			&& !$sender->hasPermission("funclifecycle.perm.op")
			&& $sender->hasPermission("funclifecycle.perm.notop")
			&& !$sender->hasPermission("funclifecycle.perm.false")
			&& !$sender->hasPermission("funclifecycle.perm.unknown")
			&& $sender->isPermissionSet("funclifecycle.perm.true")
			&& !$sender->isPermissionSet("funclifecycle.perm.op");
		$sender->setOp(true);
		$sender->recalculatePermissions();
		$opOk = $sender->isOp()
			&& $sender->hasPermission("funclifecycle.perm.true")
			&& $sender->hasPermission("funclifecycle.perm.op")
			&& !$sender->hasPermission("funclifecycle.perm.notop")
			&& !$sender->hasPermission("funclifecycle.perm.false")
			&& $sender->hasPermission("funclifecycle.perm.unknown")
			&& $sender->isPermissionSet("funclifecycle.perm.op");
		$results[] = [
			"permission_defaults_and_op",
			$nonOpOk && $opOk,
			"default true/notop/op/false and global default permission scale with op"
		];

		$manager->addPermission(new Permission("funclifecycle.perm.parent", "", Permission::DEFAULT_FALSE, [
			"funclifecycle.perm.child" => true,
			"funclifecycle.perm.extra" => false
		]));
		$manager->addPermission(new Permission("funclifecycle.perm.child", "", Permission::DEFAULT_FALSE, [
			"funclifecycle.perm.leaf" => false
		]));
		$attached = new FunctionalPluginLifecycleSender($server, "PermAttached");
		$attached->recalculatePermissions();
		$before = !$attached->hasPermission("funclifecycle.perm.parent") && !$attached->hasPermission("funclifecycle.perm.child");
		$attachment = $attached->addAttachment($plugin, "funclifecycle.perm.parent", true);
		$effective = $attached->getEffectivePermissions();
		$granted = $attached->hasPermission("funclifecycle.perm.parent")
			&& $attached->hasPermission("funclifecycle.perm.child")
			&& !$attached->hasPermission("funclifecycle.perm.extra")
			&& !$attached->hasPermission("funclifecycle.perm.leaf")
			&& isset($effective["funclifecycle.perm.child"])
			&& $effective["funclifecycle.perm.child"]->getAttachment() === $attachment
			&& $effective["funclifecycle.perm.child"]->getValue() === true;
		$attachment->setPermission("funclifecycle.perm.child", false);
		$override = $attached->hasPermission("funclifecycle.perm.parent") && !$attached->hasPermission("funclifecycle.perm.child");
		$attachment->unsetPermission("funclifecycle.perm.child");
		$restored = $attached->hasPermission("funclifecycle.perm.child");
		$removal = new FunctionalPluginLifecycleRemovalExecutor();
		$attachment->setRemovalCallback($removal);
		$attachment->remove();
		$attached->removeAttachment($attachment);
		$removedOk = count($removal->removed) === 1
			&& $removal->removed[0] === $attachment
			&& !$attached->hasPermission("funclifecycle.perm.parent")
			&& !$attached->hasPermission("funclifecycle.perm.child")
			&& !$attached->isPermissionSet("funclifecycle.perm.parent");
		$results[] = [
			"permission_attachment_children_override_and_removal",
			$before && $granted && $override && $restored && $removedOk,
			"children inherit through attachments; explicit false overrides; removal callback fires once"
		];

		$disabled = self::makeInMemoryPlugin($server, "LifecycleDisabledPerm");
		$disabledMessage = self::pluginExceptionMessage(function() use ($attached, $disabled){
			$attached->addAttachment($disabled, "funclifecycle.perm.parent", true);
		});
		$attachmentMessage = self::pluginExceptionMessage(function() use ($disabled, $attached){
			new PermissionAttachment($disabled, $attached);
		});
		$results[] = [
			"permission_disabled_plugin_attachment_rejected",
			strpos($disabledMessage, "is disabled") !== false && strpos($attachmentMessage, "is disabled") !== false,
			"both PermissibleBase::addAttachment and PermissionAttachment reject disabled plugins"
		];

		$dynamic = new Permission("funclifecycle.perm.dynamic", "", Permission::DEFAULT_NOT_OP);
		$manager->addPermission($dynamic);
		$dynamicSender = new FunctionalPluginLifecycleSender($server, "PermDynamic");
		$dynamicSender->recalculatePermissions();
		$initial = $dynamicSender->hasPermission("funclifecycle.perm.dynamic");
		$dynamic->setDefault(Permission::DEFAULT_FALSE);
		$afterFalse = !$dynamicSender->hasPermission("funclifecycle.perm.dynamic");
		$dynamic->setDefault(Permission::DEFAULT_TRUE);
		$afterTrue = $dynamicSender->hasPermission("funclifecycle.perm.dynamic");
		$results[] = [
			"permission_default_change_recalculates_subscribers",
			$initial && $afterFalse && $afterTrue,
			"Permission::setDefault pushes changes to subscribed permissibles"
		];
		return $results;
	}

	private static function testGenericScheduler(array $context) : array{
		$server = $context["server"];
		$plugin = $context["plugin"];
		$results = [];

		$scheduler = self::newScheduler();
		$log = new FunctionalPluginLifecycleTaskLog();
		$immediate = new FunctionalPluginLifecycleRecordTask("immediate", $log);
		$immediateHandler = $scheduler->scheduleTask($immediate);
		$queuedBefore = $scheduler->isQueued($immediateHandler->getTaskId());
		$scheduler->mainThreadHeartbeat(0);
		$delayed = new FunctionalPluginLifecycleRecordTask("delayed", $log);
		$delayedHandler = $scheduler->scheduleDelayedTask($delayed, 5);
		$scheduler->mainThreadHeartbeat(4);
		$notYet = $log->entries === ["immediate@0"];
		$scheduler->mainThreadHeartbeat(5);
		$zero = new FunctionalPluginLifecycleRecordTask("zero", $log);
		$zeroHandler = $scheduler->scheduleDelayedTask($zero, 0);
		$scheduler->mainThreadHeartbeat(5);
		$results[] = [
			"scheduler_immediate_delayed_and_zero_delay",
			$queuedBefore
				&& $notYet
				&& $log->entries === ["immediate@0", "delayed@5", "zero@5"]
				&& !$scheduler->isQueued($immediateHandler->getTaskId())
				&& !$scheduler->isQueued($delayedHandler->getTaskId())
				&& !$scheduler->isQueued($zeroHandler->getTaskId())
				&& $immediate->getHandler() === null
				&& $delayed->runs === 1
				&& $zero->runs === 1,
			"immediate tick 0, delayed tick 5, non-positive delay becomes immediate at current tick"
		];

		$scheduler = self::newScheduler();
		$receiver = new FunctionalPluginLifecycleCallbackReceiver();
		$callbackTask = new CallbackTask([$receiver, "onCallback"], ["hello"]);
		$callbackHandler = $scheduler->scheduleTask($callbackTask);
		$scheduler->mainThreadHeartbeat(0);
		$callbackOk = $receiver->calls === [["hello", "pocketmine\\scheduler\\CallbackTask", $callbackHandler->getTaskId()]]
			&& $callbackTask->getHandler() === null;
		$log = new FunctionalPluginLifecycleTaskLog();
		$repeat = new FunctionalPluginLifecycleRecordTask("repeat", $log);
		$repeatHandler = $scheduler->scheduleRepeatingTask($repeat, 3);
		$scheduler->mainThreadHeartbeat(0);
		$scheduler->mainThreadHeartbeat(1);
		$scheduler->mainThreadHeartbeat(2);
		$scheduler->mainThreadHeartbeat(3);
		$scheduler->mainThreadHeartbeat(6);
		$scheduler->cancelTask($repeatHandler->getTaskId());
		$cancelled = $repeat->cancelled === 1 && !$scheduler->isQueued($repeatHandler->getTaskId());
		$scheduler->mainThreadHeartbeat(9);
		$results[] = [
			"scheduler_callback_repeating_and_cancel",
			$callbackOk
				&& $log->entries === ["repeat@0", "repeat@3", "repeat@6"]
				&& $cancelled
				&& $repeat->runs === 3,
			"CallbackTask receives itself; repeating period 3 fires at 0/3/6 then cancel prevents tick 9"
		];

		$scheduler = self::newScheduler();
		$log = new FunctionalPluginLifecycleTaskLog();
		$delayedRepeat = new FunctionalPluginLifecycleRecordTask("dr", $log);
		$delayedRepeatHandler = $scheduler->scheduleDelayedRepeatingTask($delayedRepeat, 2, 4);
		$scheduler->mainThreadHeartbeat(1);
		$scheduler->mainThreadHeartbeat(2);
		$scheduler->mainThreadHeartbeat(5);
		$scheduler->mainThreadHeartbeat(6);
		$scheduler->mainThreadHeartbeat(10);
		$scheduler->cancelTask($delayedRepeatHandler->getTaskId());
		$results[] = [
			"scheduler_delayed_repeating",
			$log->entries === ["dr@2", "dr@6", "dr@10"] && $delayedRepeat->cancelled === 1,
			"delayed repeating task runs first at delay 2 then every 4 ticks"
		];

		$scheduler = self::newScheduler();
		$disabled = self::makeInMemoryPlugin($server, "LifecycleDisabledTask");
		$disabledTask = new FunctionalPluginLifecyclePluginTask($disabled, new FunctionalPluginLifecycleTaskLog());
		$disabledMessage = self::pluginExceptionMessage(function() use ($scheduler, $disabledTask){
			$scheduler->scheduleTask($disabledTask);
		});
		$log = new FunctionalPluginLifecycleTaskLog();
		$owned = new FunctionalPluginLifecyclePluginTask($plugin, $log);
		$ownedHandler = $scheduler->scheduleDelayedTask($owned, 10);
		$plain = new FunctionalPluginLifecycleRecordTask("plain", $log);
		$plainHandler = $scheduler->scheduleDelayedTask($plain, 10);
		$scheduler->cancelTasks($plugin);
		$cancelOk = $owned->cancelled === 1
			&& !$scheduler->isQueued($ownedHandler->getTaskId())
			&& $scheduler->isQueued($plainHandler->getTaskId());
		$scheduler->mainThreadHeartbeat(10);
		$results[] = [
			"scheduler_plugin_task_owner_validation_and_cancel_tasks",
			strpos($disabledMessage, "while disabled") !== false
				&& $cancelOk
				&& $owned->runs === 0
				&& $plain->runs === 1
				&& $log->entries === ["plain@10"],
			"disabled owner rejected; cancelTasks cancels only matching PluginTask"
		];

		$scheduler = self::newScheduler();
		$context["logger"]->clear();
		$log = new FunctionalPluginLifecycleTaskLog();
		$throwing = new FunctionalPluginLifecycleThrowingTask($log);
		$throwingHandler = $scheduler->scheduleTask($throwing);
		$after = new FunctionalPluginLifecycleRecordTask("after", $log);
		$afterHandler = $scheduler->scheduleTask($after);
		$scheduler->mainThreadHeartbeat(0);
		$results[] = [
			"scheduler_task_exception_contained",
			$throwing->runs === 1
				&& $after->runs === 1
				&& count($log->entries) === 2
				&& in_array("throwing@0", $log->entries, true)
				&& in_array("after@0", $log->entries, true)
				&& !$scheduler->isQueued($throwingHandler->getTaskId())
				&& !$scheduler->isQueued($afterHandler->getTaskId())
				&& $context["logger"]->has("task boom")
				&& $context["logger"]->has("Could not execute task"),
			"task exception logged; same-tick task still executes and failed task is dequeued"
		];

		$scheduler = self::newScheduler();
		$pool = self::getProperty($scheduler, ServerScheduler::class, "asyncPool");
		$log = new FunctionalPluginLifecycleTaskLog();
		$cancelAll = new FunctionalPluginLifecycleRecordTask("cancelall", $log);
		$cancelAllHandler = $scheduler->scheduleRepeatingTask($cancelAll, 5);
		$scheduler->mainThreadHeartbeat(0);
		$scheduler->cancelAllTasks();
		$scheduler->mainThreadHeartbeat(5);
		$results[] = [
			"scheduler_cancel_all_tasks",
			$cancelAll->cancelled === 1
				&& !$scheduler->isQueued($cancelAllHandler->getTaskId())
				&& $pool instanceof FunctionalPluginLifecycleAsyncPoolStub
				&& $pool->removed === true
				&& $log->entries === ["cancelall@0"],
			"cancelAllTasks cancels handlers, drains queue and asks async pool to remove tasks"
		];
		return $results;
	}

	private static function testPluginUnloadAndClear(array $context) : array{
		$server = $context["server"];
		$plugin = $context["plugin"];
		$manager = $context["manager"];
		$map = $context["commandMap"];
		$scheduler = $context["scheduler"];
		$logger = $context["logger"];
		$results = [];

		$disposeSender = new FunctionalPluginLifecycleSender($server, "Dispose");
		$disposeAttachment = $disposeSender->addAttachment($plugin, "funclifecycle.cmd", true);
		$log = new FunctionalPluginLifecycleTaskLog();
		$pluginTask = new FunctionalPluginLifecyclePluginTask($plugin, $log);
		$pluginTaskHandler = $scheduler->scheduleDelayedTask($pluginTask, 5);
		$otherTask = new FunctionalPluginLifecycleRecordTask("other", $log);
		$otherTaskHandler = $scheduler->scheduleDelayedTask($otherTask, 5);
		foreach([$server->playerMetadata, $server->entityMetadata, $server->levelMetadata] as $store){
			$store->removed = [];
		}
		$server->levels[0]->blockMetadata->removed = [];
		$executor = $plugin->executor;
		$beforeDispatch = count($executor->calls);

		$manager->disablePlugin($plugin);

		$results[] = [
			"plugin_disable_hooks_and_events",
			!$plugin->isEnabled()
				&& !$manager->isPluginEnabled($plugin)
				&& $plugin->disableCalls === 1
				&& $plugin->disableEvents === ["FunctionalLifecycle"],
			"onDisable ran once and PluginDisableEvent was delivered before state change"
		];

		$event = new FunctionalPluginLifecycleEvent();
		$handlerList = $event->getHandlers();
		$manager->callEvent($event);
		$listenerCount = 0;
		foreach(HandlerList::getHandlerLists() as $list){
			$listenerCount += count($list->getRegisteredListeners($plugin));
		}
		$results[] = [
			"plugin_disable_removes_listeners",
			$listenerCount === 0 && $event->value === 0 && count($handlerList->getRegisteredListeners($plugin)) === 0,
			"HandlerList::unregisterAll removes all listeners registered by the plugin"
		];

		$scheduler->mainThreadHeartbeat(5);
		$results[] = [
			"plugin_disable_cancels_plugin_tasks",
			$pluginTask->cancelled === 1
				&& !$scheduler->isQueued($pluginTaskHandler->getTaskId())
				&& $pluginTask->runs === 0
				&& $scheduler->isQueued($otherTaskHandler->getTaskId()) === false
				&& $otherTask->runs === 1
				&& $log->entries === ["other@5"],
			"PluginManager::disablePlugin cancels owned PluginTask only; unrelated task still ran"
		];

		$metadataOk = in_array("FunctionalLifecycle", $server->playerMetadata->removed, true)
			&& in_array("FunctionalLifecycle", $server->entityMetadata->removed, true)
			&& in_array("FunctionalLifecycle", $server->levelMetadata->removed, true)
			&& in_array("FunctionalLifecycle", $server->levels[0]->blockMetadata->removed, true);
		$disposeSender->removeAttachment($disposeAttachment);
		$results[] = [
			"plugin_disable_removes_permissions_and_metadata",
			$manager->getPermission("funclifecycle.cmd") === null
				&& $metadataOk
				&& $disposeAttachment instanceof PermissionAttachment
				&& !$disposeSender->hasPermission("funclifecycle.cmd"),
			"plugin permissions/metadata removed; attachment can be removed cleanly"
		];

		$dispatched = $map->dispatch($disposeSender, "falias disabled");
		$configPath = $plugin->getDataFolder() . "config.yml";
		$configIntact = is_dir($plugin->getDataFolder())
			&& is_file($configPath)
			&& strpos((string) file_get_contents($configPath), "greeting: updated") !== false;
		$results[] = [
			"plugin_disable_command_inert_and_data_kept",
			$dispatched === true
				&& count($executor->calls) === $beforeDispatch
				&& $map->getCommand("falias") === $map->getCommand("fcmd")
				&& $configIntact,
			"PluginCommand returns false while disabled; data folder and saved config intact"
		];

		$manager->enablePlugin($plugin);
		$rawSender = new FunctionalPluginLifecycleSender($server, "Reenable");
		$beforeRaw = count($plugin->rawCalls);
		$rawDispatched = $map->dispatch($rawSender, "fraw again");
		$lastRaw = $plugin->rawCalls === [] ? null : end($plugin->rawCalls);
		$results[] = [
			"plugin_reenable_restores_state",
			$plugin->isEnabled()
				&& $plugin->enableCalls === 2
				&& count($plugin->enableEvents) === 2
				&& $manager->getPermission("funclifecycle.cmd") instanceof Permission
				&& $rawDispatched === true
				&& count($plugin->rawCalls) === $beforeRaw + 1
				&& $lastRaw === ["Reenable", "fraw", "fraw", ["again"]]
				&& $manager->getPlugin("FunctionalLifecycle") === $plugin,
			"re-enable reruns hooks/registration and command is dispatchable again"
		];

		$secondLog = new FunctionalPluginLifecycleTaskLog();
		$secondTask = new FunctionalPluginLifecyclePluginTask($plugin, $secondLog);
		$secondHandler = $scheduler->scheduleDelayedTask($secondTask, 10);
		foreach([$server->playerMetadata, $server->entityMetadata, $server->levelMetadata] as $store){
			$store->removed = [];
		}
		$server->levels[0]->blockMetadata->removed = [];
		$manager->clearPlugins();
		$scheduler->mainThreadHeartbeat(10);
		$results[] = [
			"plugin_clear_plugins_unload_cleanup",
			$manager->getPlugins() === []
				&& $manager->getPlugin("FunctionalLifecycle") === null
				&& !$plugin->isEnabled()
				&& $plugin->disableCalls === 2
				&& $secondTask->cancelled === 1
				&& $secondTask->runs === 0
				&& !$scheduler->isQueued($secondHandler->getTaskId())
				&& $manager->getPermission("funclifecycle.cmd") === null
				&& in_array("FunctionalLifecycle", $server->playerMetadata->removed, true)
				&& is_dir($plugin->getDataFolder())
				&& is_file($configPath),
			"clearPlugins disables plugins, clears registry/permissions, cancels tasks, keeps data folder"
		];
		return $results;
	}

	private static function makeInMemoryPlugin(FunctionalPluginLifecycleServer $server, string $name) : FunctionalPluginLifecyclePlugin{
		$plugin = new FunctionalPluginLifecyclePlugin();
		$description = new PluginDescription([
			"name" => $name,
			"main" => "FunctionalPluginLifecyclePlugin",
			"version" => "1.0.0",
			"api" => "2.0.0",
			"geniapi" => "1.7.3"
		]);
		$plugin->init(new FolderPluginLoader($server), $server, $description, sys_get_temp_dir() . "/zenith-unused-data-" . $name, sys_get_temp_dir() . "/zenith-unused-src-" . $name);
		return $plugin;
	}

	private static function pluginExceptionMessage(callable $callback) : string{
		try{
			$callback();
		}catch(PluginException $e){
			return $e->getMessage();
		}catch(\Throwable $e){
			return get_class($e) . ": " . $e->getMessage();
		}
		return "";
	}

	private static function newScheduler() : ServerScheduler{
		$class = new \ReflectionClass(ServerScheduler::class);
		/** @var ServerScheduler $scheduler */
		$scheduler = $class->newInstanceWithoutConstructor();
		self::setProperty($scheduler, ServerScheduler::class, "queue", new ReversePriorityQueue());
		self::setProperty($scheduler, ServerScheduler::class, "asyncPool", new FunctionalPluginLifecycleAsyncPoolStub());
		self::setProperty($scheduler, ServerScheduler::class, "tasks", []);
		self::setProperty($scheduler, ServerScheduler::class, "currentTick", 0);
		self::setProperty($scheduler, ServerScheduler::class, "ids", 1);
		return $scheduler;
	}

	private static function setProperty($object, string $class, string $name, $value) : void{
		$property = new \ReflectionProperty($class, $name);
		$property->setAccessible(true);
		$property->setValue($object, $value);
	}

	private static function getProperty($object, string $class, string $name){
		$property = new \ReflectionProperty($class, $name);
		$property->setAccessible(true);
		return $property->getValue($object);
	}

	private static function removeDirectory(string $directory) : void{
		if(!is_dir($directory)){
			return;
		}
		$children = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach($children as $entry){
			if($entry->isDir() and !$entry->isLink()){
				@rmdir($entry->getPathname());
			}else{
				@unlink($entry->getPathname());
			}
		}
		@rmdir($directory);
	}
}
