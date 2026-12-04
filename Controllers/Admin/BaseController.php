<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

use App\Http\Responses\ApiResponse;
use App\Models\AdminUser;
use Illuminate\Routing\Controller;

/**
 * 后台控制器基类
 *
 * 集中处理业务权限校验。
 *
 * 为什么不用 `can:` 路由中间件：
 * 框架未注册 Gate（全局无 `Gate::define`），`can:xxx` 会对所有人（含超管）
 * 返回 403；框架自带的 `permission` 中间件（CheckPermission）只解析
 * `api/admin/` 前缀的路由，应用路由走不到它的权限码推导逻辑。
 * 因此应用内统一在控制器入口调用 `hasPermission()` 自行校验。
 *
 * 权限码与 manifest.json 的 permissions 声明一一对应：
 * - cmspro.aibase.manage            概览与总览
 * - cmspro.aibase.provider.manage   供应商增删改
 * - cmspro.aibase.model.manage      模型增删改
 * - cmspro.aibase.default.manage    默认模型设置
 * - cmspro.aibase.workbench.use     测试工作台
 * - cmspro.aibase.usage.view        用量统计查看
 * - cmspro.aibase.log.view          调用日志查看
 * - cmspro.aibase.settings.manage   基座设置读写
 */
abstract class BaseController extends Controller
{
    /**
     * 校验当前管理员是否具备指定权限
     *
     * AdminUser::hasPermission() 内部已对 super_admin 角色直接放行，
     * 这里不再重复判断超管。
     */
    protected function hasPermission(string $code): bool
    {
        /** @var AdminUser|null $user */
        $user = auth('admin')->user();

        if ($user === null) {
            return false;
        }

        return $user->hasPermission($code);
    }

    /**
     * 无权限时的统一 JSON 响应
     *
     * 用 40301（与应用内其他 4xxxx 业务码同段），HTTP 保持 200，
     * 与框架 ApiResponse 的既有约定一致——前端按 code 分支处理。
     */
    protected function denyResponse(string $message = '无访问权限')
    {
        return response()->json(ApiResponse::error(40301, $message));
    }

    /**
     * 无权限时的页面级响应
     *
     * 页面路由被拒时不能返回 JSON，给一个可读的提示页，
     * 避免管理员看到裸露的 JSON 文本。
     */
    protected function denyPage(string $message = '无访问权限')
    {
        return response(
            '<!DOCTYPE html><html><head><meta charset="utf-8"><title>无访问权限</title>'
            . '<link rel="stylesheet" href="' . asset('CmsProUi/font-awesome/4.7.0/css/font-awesome.min.css') . '">'
            . '<style>body{font-family:-apple-system,"Microsoft YaHei",sans-serif;display:flex;'
            . 'align-items:center;justify-content:center;height:100vh;margin:0;color:#5f5f5f;}'
            . '.box{text-align:center;}.icon{font-size:48px;color:#ffb800;margin-bottom:16px;}'
            . '</style></head><body><div class="box"><div class="icon"><i class="fa fa-exclamation-triangle"></i></div>'
            . '<div>' . e($message) . '</div>'
            . '<div style="margin-top:8px;font-size:12px;color:#999;">请联系管理员分配「AI基座」相关权限</div>'
            . '</div></body></html>',
            403
        );
    }
}