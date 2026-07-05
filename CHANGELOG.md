<p align="center">
  <img src="public/assets/mail-app-logo.svg" width="72" alt="Mail App Logo">
</p>

# Changelog

All notable changes to Mail App are documented in this file.

## v1.0.0 - 2026-07-05

Mail App 首个公开版本，包含邮箱账号管理、Microsoft Graph 邮件查看、设备码授权、普通用户权限、加密备份和 Docker / 1Panel 部署支持。

### Highlights

- 自托管 Outlook / Microsoft 365 邮箱管理后台
- 使用 Microsoft Graph API 查看邮件、搜索邮件和查看正文
- 支持设备码登录 Microsoft 应用，不依赖 Redirect URI
- 支持管理员和普通用户两种权限
- 支持普通用户邮箱分配，普通用户仅可查看被分配邮箱
- 支持 `.mailvault` 加密导出与导入，可跨服务器恢复账号信息
- 提供 Docker Compose 与 1Panel 部署说明
- 提供自定义 Mail App 图标与 favicon

### Added

- 管理员初始化安装与登录
- 邮箱账号新增、编辑、删除和状态查看
- 批量导入邮箱账号
- 支持 `邮箱----密码`
- 支持 `邮箱----密码----client_id----refresh_token`
- 支持 `邮箱----client_id----refresh_token`
- Microsoft Graph 邮件列表
- 邮件搜索
- 邮件正文查看
- 普通文件附件下载
- 设备码登录并自动保存 `refresh_token`
- 手动更新 Client ID / Refresh Token
- 普通用户创建、编辑、删除
- 邮箱账号分配
- 普通用户只读邮件权限
- 邮箱密码、client secret、refresh token 加密落库
- 敏感字段圆点显示
- `.mailvault` 密码加密包导出
- `.mailvault` 密码加密包导入
- Dockerfile
- Docker Compose 配置
- 1Panel + OpenResty 反向代理部署说明
- 响应式后台 UI
- 主题切换
- MIT License

### Security Notes

- 数据库加密字段依赖 `.env` 中的 `APP_KEY`
- `.mailvault` 导出包不依赖 `APP_KEY`，只依赖导出时设置的包密码
- `.env`、SQLite 数据库和 `.mailvault` 文件都应视为敏感文件
- 生产环境建议使用 HTTPS，并通过反向代理访问
- 容器端口默认只绑定到 `127.0.0.1:18080`

### Acknowledgements

- 前端视觉风格参考了 [router-for-me/Cli-Proxy-API-Management-Center](https://github.com/router-for-me/Cli-Proxy-API-Management-Center)
- 感谢 Router-For.ME 项目的开源工作
