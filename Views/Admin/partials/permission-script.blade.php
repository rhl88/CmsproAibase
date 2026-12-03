<script>
/**
 * 权限上下文（供子页面做按钮级隐藏）
 *
 * 只负责「看不见」，不负责「不能做」——真正的拦截在后端控制器里。
 * 前端隐藏只是减少误点，绝不能作为安全边界。
 *
 * 超管的权限列表按 ['*'] 表示，hasPermission 直接放行。
 */
window.CMSPRO_PERMISSIONS = @json(
    auth('admin')->check()
        ? (auth('admin')->user()->isSuperAdmin() ? ['*'] : auth('admin')->user()->getAllPermissions())
        : []
);

/**
 * 判断当前用户是否具备某权限码
 *
 * @param {string} code 权限码，如 cmspro.aibase.model.manage
 * @returns {boolean}
 */
window.hasPermission = function (code) {
    if (!code) {
        return true;
    }

    if (window.CMSPRO_PERMISSIONS.indexOf('*') !== -1) {
        return true;
    }

    return window.CMSPRO_PERMISSIONS.indexOf(code) !== -1;
};

/**
 * 按 data-permission 隐藏无权限的工具栏按钮
 *
 * 只处理 <button>，<a> 下拉触发器不参与（其菜单项各自带 permission 属性）。
 */
window.hidePermButtons = function () {
    document.querySelectorAll('button[data-permission]').forEach(function (el) {
        if (!window.hasPermission(el.getAttribute('data-permission'))) {
            el.style.display = 'none';
        }
    });
};

document.addEventListener('DOMContentLoaded', function () {
    window.hidePermButtons();
});
</script>