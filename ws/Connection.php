<?php
/**
 * Connection - WebSocket 连接封装
 * 
 * 封装单个 WS 连接的元数据与状态管理。
 */

use Workerman\Connection\TcpConnection;

class Connection
{
    /** @var TcpConnection Workerman 原生连接 */
    private TcpConnection $raw;

    /** @var int|null 用户 ID（auth 后赋值） */
    private ?int $uid = null;

    /** @var string|null 当前房间号 */
    private ?string $roomId = null;

    /** @var bool 是否已认证 */
    private bool $authed = false;

    /** @var int 最后活跃时间（Unix timestamp） */
    private int $lastActive;

    /** @var bool 是否正在重连 */
    private bool $reconnecting = false;

    /** @var bool 是否已被新连接替换（重连场景） */
    private bool $replaced = false;

    public function __construct(TcpConnection $connection)
    {
        $this->raw = $connection;
        $this->lastActive = time();
    }

    /** 更新最后活跃时间 */
    public function touch(): void
    {
        $this->lastActive = time();
    }

    /**
     * 标记认证，绑定 uid
     * @param int $uid
     */
    public function auth(int $uid): void
    {
        $this->uid = $uid;
        $this->authed = true;
        $this->lastActive = time();
    }

    /** 是否已认证 */
    public function isAuthed(): bool
    {
        return $this->authed;
    }

    /** 获取用户 ID */
    public function getUid(): ?int
    {
        return $this->uid;
    }

    /** 获取当前房间号 */
    public function getRoomId(): ?string
    {
        return $this->roomId;
    }

    /** 设置房间号 */
    public function setRoom(string $roomId): void
    {
        $this->roomId = $roomId;
        $this->lastActive = time();
    }

    /** 离开房间 */
    public function leaveRoom(): void
    {
        $this->roomId = null;
    }

    /**
     * 发送 JSON 消息
     * @param array $data
     */
    public function send(array $data): void
    {
        $this->raw->send(json_encode($data, JSON_UNESCAPED_UNICODE));
        $this->lastActive = time();
    }

    /** 关闭连接 */
    public function close(): void
    {
        $this->raw->close();
    }

    /** 获取最后活跃时间 */
    public function getLastActive(): int
    {
        return $this->lastActive;
    }

    /** 设置重连标记 */
    public function setReconnecting(bool $reconnecting): void
    {
        $this->reconnecting = $reconnecting;
    }

    /** 是否正在重连 */
    public function isReconnecting(): bool
    {
        return $this->reconnecting;
    }

    /** 标记已被新连接替换 */
    public function markReplaced(): void
    {
        $this->replaced = true;
    }

    /** 是否已被替换 */
    public function isReplaced(): bool
    {
        return $this->replaced;
    }
}
