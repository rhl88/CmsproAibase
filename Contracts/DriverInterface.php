<?php

namespace App\Apps\CmsproAibase\Contracts;

use App\Apps\CmsproAibase\Models\Model;
use App\Apps\CmsproAibase\Models\Provider;
use App\Apps\CmsproAibase\Support\AiResult;

/**
 * 供应商驱动契约
 *
 * 每种上游协议实现一个驱动，AiManager 按 provider.driver 解析。
 * 驱动只负责「协议翻译 + HTTP 收发」，不处理重试、日志、模型路由，
 * 这些横切关注点由 AbstractDriver 与 AiManager 统一承担。
 */
interface DriverInterface
{
    /**
     * 驱动标识，与 provider.driver 对应
     */
    public static function driverName(): string;

    /**
     * 驱动中文名，用于后台下拉
     */
    public static function driverLabel(): string;

    /**
     * 该驱动是否需要 API 密钥（Ollama 等本地服务不需要）
     */
    public static function requiresApiKey(): bool;

    /**
     * 该驱动默认的模型发现接口路径
     */
    public static function defaultModelsEndpoint(): string;

    /**
     * 非流式对话
     *
     * @param array $messages 归一化消息数组 [{role, content, tool_calls?, tool_call_id?}]
     * @param array $options  temperature/max_tokens/top_p/tools/tool_choice/response_format 等
     */
    public function chat(Provider $provider, Model $model, array $messages, array $options = []): AiResult;

    /**
     * 流式对话
     *
     * 实现方必须在收到每个增量文本时调用 $onDelta(string $text, array $raw)；
     * 收到推理内容时调用 $onDelta 并带 ['reasoning' => true] 标记；
     * 结束时返回完整结果（含累计文本与用量）。
     *
     * @param callable $onDelta 增量回调
     */
    public function stream(Provider $provider, Model $model, array $messages, array $options, callable $onDelta): AiResult;

    /**
     * 文本向量化
     *
     * @param string[] $inputs 一批文本
     * @return float[][] 与输入顺序一一对应的向量数组
     */
    public function embed(Provider $provider, Model $model, array $inputs, array $options = []): array;

    /**
     * 重排
     *
     * @param string   $query     查询文本
     * @param string[] $documents 候选文档
     * @return array<int, array{index:int, score:float}> 按得分降序
     */
    public function rerank(Provider $provider, Model $model, string $query, array $documents, array $options = []): array;

    /**
     * 图像生成
     *
     * @return array{images: array<int, array{url?:string, b64?:string}>, usage: array}
     */
    public function image(Provider $provider, Model $model, string $prompt, array $options = []): AiResult;

    /**
     * 视频生成
     *
     * 上游多为异步任务（提交 → 轮询 → 取内容），实现方自行完成轮询；
     * 也兼容同步返回 url/b64 的网关。
     *
     * @return array{videos: array<int, array{url?:string, b64?:string, mime?:string}>}
     */
    public function video(Provider $provider, Model $model, string $prompt, array $options = []): AiResult;

    /**
     * 反查异步视频任务状态（单次查询，不轮询）
     *
     * 用于补收「处理中」日志：任务已完成则携带可播放内容返回；
     * 仍在进行则返回 data.state（queued/in_progress 等）；
     * 上游判定失败则抛出 AiException。
     */
    public function queryVideo(Provider $provider, Model $model, string $taskId): AiResult;

    /**
     * 音频生成（语音合成）
     *
     * @param string $input 待合成的文本
     * @return array{audio: array{b64?:string, url?:string, mime:string}}
     */
    public function audio(Provider $provider, Model $model, string $input, array $options = []): AiResult;

    /**
     * 拉取供应商可用模型标识列表
     *
     * @return array<int, array{key:string, name?:string}>
     */
    public function listModels(Provider $provider): array;
}