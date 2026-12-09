<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Services\OfficialAuth;
use App\Apps\CmsproAibase\Services\OfficialGateway;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * CMSPRO 官方模型对接
 *
 * 分两步：
 * 1. 登录授权（connectUrl → 官网 SSO → callback → done）：拿到本站点令牌，
 *    与 AI 开发助手完全同一套契约，只是站点身份换成 aibase_ 前缀。
 * 2. 取模型（status 展示套餐 + 模型清单；sync 把清单落成本地供应商与模型行）。
 *
 * 权限沿用模型管理权限（cmspro.aibase.model.manage），因为动作结果是增删模型行。
 */
class OfficialController extends BaseController
{
    public function __construct(
        protected OfficialGateway $gateway,
        protected OfficialAuth $auth
    ) {
    }

    /**
     * 对接状态与预填信息（含官方登录态、套餐、模型清单）
     */
    public function status()
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        return response()->json(ApiResponse::success($this->gateway->status()));
    }

    /**
     * 取官方登录授权地址（供前端弹窗跳转）
     *
     * 这里只回一次性授权地址，站点密钥不出服务端；前端拿不到也用不上。
     */
    public function connectUrl(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $result = $this->auth->authorizeUrl((string) $request->input('sid', ''));

        if (! $result['success'] || $result['url'] === '') {
            return response()->json(ApiResponse::error(40002, $result['message'] !== '' ? $result['message'] : '官网未返回授权地址'));
        }

        return response()->json(ApiResponse::success(['url' => $result['url']], '已生成授权地址'));
    }

    /**
     * 官网回跳：消费 state → 换站点令牌 → 落库 → 跳结果页
     *
     * 失败也跳到结果页（带原因），避免用户停在接口 JSON 页看不懂。
     */
    public function callback(Request $request)
    {
        $state = (string) $request->query('state', '');
        $ticket = (string) $request->query('ticket', '');
        $context = $this->auth->consumeState($state);
        $sid = (string) ($context['sid'] ?? '');

        if ($context === null) {
            return redirect($this->doneUrl(false, '登录状态已失效（可能超过 10 分钟或已使用过），请回到模型管理页重新登录', $sid));
        }

        if ($ticket === '') {
            return redirect($this->doneUrl(false, '官网未返回授权票据，请重新登录', $sid));
        }

        $result = $this->auth->exchange($ticket);

        if (! $result['success'] || $result['token'] === '') {
            return redirect($this->doneUrl(false, $result['message'] !== '' ? $result['message'] : '令牌兑换失败', $sid));
        }

        $this->auth->storeToken($result);
        $this->gateway->forgetSnapshot();

        Log::info('AI基座已登录 CMSPRO 官方账号', [
            'site_id' => (string) ($this->auth->account()?->client_id ?? ''),
            'official_uid' => (string) ($this->auth->account()?->official_uid ?? ''),
        ]);

        return redirect($this->doneUrl(true, '', $sid));
    }

    /**
     * 登录结果页（成功后 postMessage 通知父页面并自动关窗）
     */
    public function done(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            // 结果页是独立弹窗页面，没有后台框架的 403 模板，直接回纯文本即可
            return response('无权限查看此页面', 403);
        }

        return view('cmspro.aibase::Admin.official_done', [
            'ok' => (string) $request->query('ok', '0') === '1',
            'message' => (string) $request->query('msg', ''),
            'sid' => (string) $request->query('sid', ''),
        ]);
    }

    /**
     * 保存官网地址并完成站点登记
     *
     * 只影响「连哪个官网」，不影响已拿到的令牌；换官网后需重新登录授权。
     */
    public function saveBase(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $result = $this->auth->saveBaseUrl((string) $request->input('base', ''));

        if (! $result['ok']) {
            return response()->json(ApiResponse::error(40002, $result['message']));
        }

        $this->gateway->forgetSnapshot();

        return response()->json(ApiResponse::success([
            'base' => $this->auth->baseUrl(),
            'site_id' => $result['site_id'],
        ], $result['message']));
    }

    /**
     * 断开官方连接（保留站点身份，便于再次登录）
     */
    public function disconnect()
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $this->auth->disconnect();
        $this->gateway->forgetSnapshot();

        return response()->json(ApiResponse::success([], '已断开 CMSPRO 官方账号，本地已同步的模型保留'));
    }

    /**
     * 验证令牌并同步官方模型
     */
    public function sync(Request $request)
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        $result = $this->gateway->sync(
            (string) $request->input('base', ''),
            (string) $request->input('token', ''),
            (string) $request->input('site_id', '')
        );

        if (! $result['ok']) {
            return response()->json(ApiResponse::error(40002, $result['message']));
        }

        return response()->json(ApiResponse::success($result['data'] ?? [], $result['message']));
    }

    protected function doneUrl(bool $ok, string $message, string $sid): string
    {
        $query = ['ok' => $ok ? '1' : '0'];

        if ($message !== '') {
            $query['msg'] = $message;
        }

        if ($sid !== '') {
            $query['sid'] = $sid;
        }

        return '/admin/cmspro/aibase/official/done?' . http_build_query($query);
    }
}
