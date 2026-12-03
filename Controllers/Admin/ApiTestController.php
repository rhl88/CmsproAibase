<?php

namespace App\Apps\CmsproAibase\Controllers\Admin;

/**
 * 接口测试页
 *
 * 「测试加强版」工作台入口：左侧接口配置卡 + 右侧测试面板，
 * 覆盖语言、向量、重排、图像、视频、音频六类模型。
 *
 * 页面本身只负责渲染，所有测试请求复用测试工作台的后端接口
 * （WorkbenchController 与 ModelController::options），
 * 权限口径与测试工作台保持一致（cmspro.aibase.workbench.use）。
 */
class ApiTestController extends BaseController
{
    /**
     * 渲染接口测试页
     *
     * 无权限时返回 403 提示页（与工作台等其他页面入口一致）。
     */
    public function index()
    {
        if (! $this->hasPermission('cmspro.aibase.workbench.use')) {
            return $this->denyPage('无权限操作此功能');
        }

        return view('cmspro.aibase::Admin.api-test.index');
    }
}
