#!/bin/bash

# This is the start.sh file for Genisys
# Please input ./start.sh to start server

# Variable define
DIR="$(cd -P "$( dirname "${BASH_SOURCE[0]}" )" && pwd)"

# Change Directory
cd "$DIR"

DO_LOOP="no"
PHP_BINARY=""
POCKETMINE_FILE=""

# 设置 PHP 路径为已编译的路径
# PHP_BINARY="/usr/local/php73/bin/php"

# 检查 PHP 是否存在
# if [ ! -f "$PHP_BINARY" ]; then
#     echo "[ERROR] 未找到 PHP 文件: $PHP_BINARY"
#     exit 1
# fi

check_php_version() {
    local php="$1"
    local resolved="$php"
    if [ ! -x "$php" ]; then
        resolved=$(command -v "$php" 2>/dev/null)
        if [ -z "$resolved" ]; then
            return 1
        fi
    fi
    local version
    version=$("$resolved" -nr 'echo PHP_MAJOR_VERSION.".".PHP_MINOR_VERSION;' 2>/dev/null)
    case "$version" in
        7.3|7.4|8.0|8.1|8.2|8.3)
            return 0
            ;;
    esac
    return 1
}

for candidate in ./bin/php php83 /usr/local/bin/php83 /usr/local/php83/bin/php ./bin/php83/bin/php php82 /usr/local/bin/php82 /usr/local/php82/bin/php ./bin/php82/bin/php php81 /usr/local/bin/php81 /usr/local/php81/bin/php ./bin/php81/bin/php php80 /usr/local/bin/php80 /usr/local/php80/bin/php ./bin/php80/bin/php php73 /usr/local/bin/php73 /usr/local/php73/bin/php ./bin/php73/bin/php php74 /usr/local/bin/php74 /usr/local/php74/bin/php ./bin/php74/bin/php /usr/bin/php; do
    if check_php_version "$candidate"; then
        if [ -x "$candidate" ]; then
            PHP_BINARY="$candidate"
        else
            PHP_BINARY=$(command -v "$candidate" 2>/dev/null)
        fi
        break
    fi
done

if [ -z "$PHP_BINARY" ]; then
    echo "[ERROR] 未找到 PHP 可执行文件 或 PHP 版本不在 7.3-8.3 之间"
    exit 1
fi

# 检查核心文件
if [ -f ./PocketMine-iTX.phar ]; then
    POCKETMINE_FILE="./PocketMine-iTX.phar"
elif [ -f ./Genisys*.phar ]; then
    # 修复通配符问题
    POCKETMINE_FILE=$(ls ./Genisys*.phar 2>/dev/null | head -n1)
elif [ -f ./Zenith*.phar ]; then
    POCKETMINE_FILE=$(ls ./Zenith*.phar 2>/dev/null | head -n1)
elif [ -f ./PocketMine-MP.phar ]; then
    POCKETMINE_FILE="./PocketMine-MP.phar"
elif [ -f ./src/pocketmine/PocketMine.php ]; then
    POCKETMINE_FILE="./src/pocketmine/PocketMine.php"
elif ls ./Incore*.phar 1> /dev/null 2>&1; then
    # 修复通配符问题
    POCKETMINE_FILE=$(ls ./Incore*.phar 2>/dev/null | head -n1)
else
    echo "[ERROR] 未找到 PocketMine 核心"
    exit 1
fi

# 检查是否找到了有效的核心文件
if [ -z "$POCKETMINE_FILE" ] || [ ! -f "$POCKETMINE_FILE" ]; then
    echo "[ERROR] 未找到有效的 PocketMine 核心文件"
    exit 1
fi

echo "[INFO] 使用核心文件: $POCKETMINE_FILE"

# 设置 php.ini 路径
if [ -f "./php.ini" ]; then
    PHP_INI_FILE="./php.ini"
elif PHP_INI_FILE=$("$PHP_BINARY" -r 'echo php_ini_loaded_file();' 2>/dev/null) && [ -n "$PHP_INI_FILE" ] && [ -f "$PHP_INI_FILE" ]; then
    :
elif [ -f "/usr/local/php73/lib/php.ini" ] && "$PHP_BINARY" -nr 'exit(PHP_MAJOR_VERSION === 7 && PHP_MINOR_VERSION <= 4 ? 0 : 1);' 2>/dev/null; then
    PHP_INI_FILE="/usr/local/php73/lib/php.ini"
elif [ -f "/etc/php.ini" ]; then
    PHP_INI_FILE="/etc/php.ini"
else
    PHP_INI_FILE=""
fi

if [ -n "$PHP_INI_FILE" ] && [ -f "$PHP_INI_FILE" ]; then
    PHP_INI_OPTION="-c"
    PHP_INI_PATH="$PHP_INI_FILE"
else
    echo "[WARNING] 未找到 php.ini: ${PHP_INI_FILE:-<none>}"
    PHP_INI_OPTION=""
fi

set +e
LOOPS=0

while [ "$LOOPS" -eq 0 ] || [ "$DO_LOOP" == "yes" ]; do
    if [ "$DO_LOOP" == "yes" ]; then
        if [ -n "$PHP_INI_OPTION" ]; then
            "$PHP_BINARY" $PHP_INI_OPTION "$PHP_INI_PATH" "$POCKETMINE_FILE" "$@"
        else
            "$PHP_BINARY" "$POCKETMINE_FILE" "$@"
        fi
    else
        if [ -n "$PHP_INI_OPTION" ]; then
            "$PHP_BINARY" $PHP_INI_OPTION "$PHP_INI_PATH" "$POCKETMINE_FILE" "$@"
        else
            "$PHP_BINARY" "$POCKETMINE_FILE" "$@"
        fi
        break
    fi
    ((LOOPS++))
done

if [ ${LOOPS} -gt 1 ]; then
    echo "[INFO] 重启 $LOOPS 次"
fi

exit 0
