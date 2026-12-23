<style>
    /* 表单标签统一宽度：5 字标签与 field-tips 图标不再挤压输入框，长短标签的控件左边界保持一致 */
    .layui-form .layui-form-label {
        width: 130px;
        box-sizing: border-box;
        white-space: nowrap;
        text-align: left;
        margin-right: 15px;
    }
    .layui-form .layui-input-block { margin-left: 145px; }
    /* 供应商表单内嵌「调度策略」项：保持同样可容纳 5 字与问号图标的宽度，但不额外叠加大缩进 */
    .layui-form .key-policy-item > .layui-form-label { width: 130px; padding-left: 0; margin-right: 12px; }
    .layui-form .key-policy-item > .layui-input-block { margin-left: 142px; }
</style>