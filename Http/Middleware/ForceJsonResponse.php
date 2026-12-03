<?php

namespace App\Apps\CmsproAibase\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * 强制 JSON 响应中间件
 *
 * 解决的问题：
 * Laravel 的 `validate()` 失败时，若请求头没有 Accept: application/json，
 * `expectsJson()` 返回 false，ValidationException 会被转成 302 重定向到
 * 上一页/首页。前端用 fetch 调用接口时，拿到的是一段 HTML 重定向页，
 * JSON 解析直接抛异常，用户看到的是「请求失败」而非「请填写某某字段」。
 *
 * 做法：进入路由前把 Accept 头改写为 application/json，使 expectsJson()
 * 恒为真，从而让所有异常（校验失败、模型未找到、鉴权失败）都走 JSON 分支。
 *
 * 为什么在中间件里改而不是要求前端加头：
 * 前端几十处 Ajax 调用、部分还走 file_get_contents 式的第三方接入，
 * 逐个加头迟早漏一个；在服务端统一强制更可靠，也让接口对调用方更宽容。
 */
class ForceJsonResponse
{
    public function handle(Request $request, Closure $next): Response
    {
        // 只补头，不覆盖调用方显式声明的 Accept（如 text/event-stream）
        if (! $request->headers->has('Accept') || ! $this->isStreamRequest($request)) {
            $request->headers->set('Accept', 'application/json');
        }

        return $next($request);
    }

    /**
     * SSE 流式请求需要保留原有 Accept
     *
     * 流式接口若被改成 application/json，虽不影响控制器直接输出，
     * 但会误导后续中间件判断，这里显式放行。
     */
    protected function isStreamRequest(Request $request): bool
    {
        $accept = (string) $request->headers->get('Accept', '');

        return str_contains($accept, 'text/event-stream');
    }
}