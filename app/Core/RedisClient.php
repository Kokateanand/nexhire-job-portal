<?php
/**
 * NexHire - Lightweight Socket-Based Redis Client (RESP Protocol Implementation)
 * Provides key-value operations and auto-increments without native extension requirements.
 */

class RedisClient {
    private static $connection = null;
    private static bool $hasFailed = false;

    /**
     * Establish raw TCP socket connection to Redis
     */
    public static function connect(): bool {
        if (defined('REDIS_ENABLED') && !REDIS_ENABLED) {
            return false;
        }
        if (self::$hasFailed) {
            return false;
        }
        if (self::$connection !== null) {
            return true;
        }

        $host = defined('REDIS_HOST') ? REDIS_HOST : '127.0.0.1';
        $port = defined('REDIS_PORT') ? REDIS_PORT : 6379;
        $timeout = defined('REDIS_TIMEOUT') ? REDIS_TIMEOUT : 1.0;
        $password = defined('REDIS_PASS') ? REDIS_PASS : '';

        // Prevent warnings/errors from outputting to UI/CLI if Redis is offline
        $errno = 0;
        $errstr = '';
        $remoteAddress = "tcp://{$host}:{$port}";
        
        $sockErr = null;
        $connFn = static fn () => stream_socket_client(
            $remoteAddress,
            $errno,
            $errstr,
            $timeout,
            STREAM_CLIENT_CONNECT
        );
        self::$connection = function_exists('nhStreamCall') ? nhStreamCall($connFn, $sockErr) : $connFn();

        if (!self::$connection) {
            self::$hasFailed = true;
            if ($sockErr !== null) {
                error_log("[RedisClient] Connection failed to {$remoteAddress}: {$sockErr}");
            }
            return false;
        }

        // Set stream timeout for reading/writing
        $sec = (int) $timeout;
        $usec = (int) (($timeout - $sec) * 1000000);
        if (is_resource(self::$connection)) {
            stream_set_timeout(self::$connection, $sec, $usec);
        }

        // Handle authorization if password is provided
        if ($password !== '') {
            $response = self::execute(['AUTH', $password]);
            if ($response !== 'OK' && $response !== true) {
                self::close();
                self::$hasFailed = true;
                return false;
            }
        }

        return true;
    }

    /**
     * Check if Redis server connection is available
     */
    public static function isAvailable(): bool {
        return self::connect();
    }

    /**
     * Close the connection
     */
    public static function close(): void {
        if (is_resource(self::$connection)) {
            if (function_exists('nhStreamCall')) {
                nhStreamCall(static fn () => fclose(self::$connection), $_);
            } else {
                fclose(self::$connection);
            }
            self::$connection = null;
        }
    }

    /**
     * Send command using RESP protocol and return the parsed result
     * 
     * @param array $args Commands and arguments (e.g. ['SET', 'key', 'value', 'EX', 60])
     * @return mixed Parsed response from Redis, or null/false on failure
     */
    public static function execute(array $args): mixed {
        if (!self::connect()) {
            return false;
        }

        // Serialize command into RESP format
        // *<number of arguments>\r\n$<length of arg 1>\r\n<arg 1>\r\n...
        $cmd = '*' . count($args) . "\r\n";
        foreach ($args as $arg) {
            $argStr = (string) $arg;
            $cmd .= '$' . strlen($argStr) . "\r\n" . $argStr . "\r\n";
        }

        // Send to socket
        $written = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => fwrite(self::$connection, $cmd), $_)
            : fwrite(self::$connection, $cmd);
        if ($written === false) {
            self::close();
            self::$hasFailed = true;
            return false;
        }

        // Parse response
        return self::parseResponse();
    }

    /**
     * Parse Redis RESP protocol responses
     */
    private static function parseResponse(): mixed {
        $line = function_exists('nhStreamCall')
            ? nhStreamCall(static fn () => fgets(self::$connection), $_)
            : fgets(self::$connection);
        if ($line === false || $line === '') {
            self::close();
            self::$hasFailed = true;
            return false;
        }

        $type = $line[0];
        $value = substr(rtrim($line, "\r\n"), 1);

        switch ($type) {
            case '+': // Simple Strings
                return $value;

            case '-': // Error messages
                return false;

            case ':': // Integers
                return (int) $value;

            case '$': // Bulk Strings
                $length = (int) $value;
                if ($length === -1) {
                    return null; // Key doesn't exist
                }
                
                $data = '';
                $readLength = 0;
                while ($readLength < $length) {
                    $chunk = function_exists('nhStreamCall')
                        ? nhStreamCall(static fn () => fread(self::$connection, min(8192, $length - $readLength)), $_)
                        : fread(self::$connection, min(8192, $length - $readLength));
                    if ($chunk === false || $chunk === '') {
                        self::close();
                        self::$hasFailed = true;
                        return false;
                    }
                    $data .= $chunk;
                    $readLength += strlen($chunk);
                }
                
                // Read trailing CRLF
                if (function_exists('nhStreamCall')) {
                    nhStreamCall(static fn () => fgets(self::$connection), $_);
                } else {
                    fgets(self::$connection);
                }
                
                return $data;

            case '*': // Arrays
                $count = (int) $value;
                if ($count === -1) {
                    return null;
                }
                
                $results = [];
                for ($i = 0; $i < $count; $i++) {
                    $results[] = self::parseResponse();
                }
                return $results;

            default:
                return false;
        }
    }

    /**
     * Ping Redis server
     */
    public static function ping(): bool {
        $res = self::execute(['PING']);
        return $res === 'PONG';
    }

    /**
     * Get a key value
     */
    public static function get(string $key): mixed {
        return self::execute(['GET', $key]);
    }

    /**
     * Set a key value with optional expiry
     */
    public static function set(string $key, string $value, ?int $expireSeconds = null): bool {
        if ($expireSeconds !== null) {
            $res = self::execute(['SET', $key, $value, 'EX', $expireSeconds]);
        } else {
            $res = self::execute(['SET', $key, $value]);
        }
        return $res === 'OK';
    }

    /**
     * Increment a numeric key value
     */
    public static function incr(string $key): int|bool {
        return self::execute(['INCR', $key]);
    }

    /**
     * Set expiration time on a key
     */
    public static function expire(string $key, int $seconds): bool {
        return (bool) self::execute(['EXPIRE', $key, $seconds]);
    }

    /**
     * Delete a key
     */
    public static function del(string $key): bool {
        return (bool) self::execute(['DEL', $key]);
    }

    /**
     * Get remaining time to live (TTL) of a key in seconds
     */
    public static function ttl(string $key): int {
        $res = self::execute(['TTL', $key]);
        return is_numeric($res) ? (int)$res : -1;
    }

    /**
     * Publish a message to a channel
     */
    public static function publish(string $channel, string $message): mixed {
        return self::execute(['PUBLISH', $channel, $message]);
    }
}
