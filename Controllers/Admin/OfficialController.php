<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Apps\CmsproAibase\Services\OfficialGateway;
use App\Http\Responses\ApiResponse;
use Illuminate\Http\Request;

/**
 * CMSPRO 官方模型对接
 *
 * 在「模型管理」页就地完成对接：填官网地址 + 站点令牌 → 校验 → 同步模型。
 * 权限沿用模型管理权限（cmspro.aibase.model.manage），因为动作结果是增删模型行。
 */
class OfficialController extends BaseController
{
    public function __construct(protected OfficialGateway $gateway)
    {
    }

    /**
     * 对接状态与预填信息
     */
    public function status()
    {
        if (! $this->hasPermission('cmspro.aibase.model.manage')) {
            return $this->denyResponse('无权限操作此功能');
        }

        return response()->json(ApiResponse::success($this->gateway->status()));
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
}
