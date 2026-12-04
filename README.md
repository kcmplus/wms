# 青禾 WMS

Laravel 13 提供作业 API，Vue 3 + TypeScript 提供两个独立入口。后台在 `/admin/`，手持端在 `/pda/`，首页跳转到后台。两个入口都可检查内部 API 连接。一期先用仓库电脑接键盘模式扫码枪，在后台首页检查扫码及回车。PDA 作业排在电脑试点之后，进度见 [TODO](./doc/TODO.md)。业务功能按[一期开发任务清单](./doc/青禾WMS-一期开发任务与验收清单.md)继续接入。

项目方案、业务流程及开发清单见[项目文档目录](./doc/)。

## 本地运行

需要 Docker Compose 和 Node.js 24（或 22.18 以上的 22.x）及 pnpm 10.33.4。开发容器提供 PHP 8.4、Composer 2 和 PostgreSQL 17。以下命令在项目根目录执行。

**首次初始化**时从模板创建 `backend/.env`，为 `DB_PASSWORD` 填入本地数据库密码。已有环境保留其数据库密码和 APP_KEY。

```sh
cp -n backend/.env.example backend/.env
docker compose --env-file backend/.env build api
docker compose --env-file backend/.env run --rm api composer install
docker compose --env-file backend/.env run --rm api php artisan key:generate
docker compose --env-file backend/.env run --rm api php artisan migrate
(cd frontend && pnpm install --frozen-lockfile && pnpm build)
docker compose --env-file backend/.env up -d
```

打开 [仓库后台](http://127.0.0.1:8000/admin/) 或 [PDA 作业台](http://127.0.0.1:8000/pda/)。以后启动只需执行上面的 `up -d`。本地端口绑定回环地址。PDA 真机联调时另行配置仓内可访问的开发地址。

**前端热更新**时，在 `frontend/` 执行 `pnpm dev` 打开[后台开发入口](http://localhost:5173/admin/)，执行 `pnpm dev:pda` 打开[PDA 开发入口](http://localhost:5174/pda/)。两个开发服务均向 Laravel 代理请求，默认端口 8000，可用 `WMS_API_ORIGIN` 覆盖。生产构建分别写入 `backend/public/build/admin/` 和 `backend/public/build/pda/`。

## 电脑后台框架

后台以 [Vue Vben Admin v5.7.0](https://github.com/vbenjs/vue-vben-admin/releases/tag/v5.7.0) 的官方 Ant Design Vue 应用 `apps/web-antd` 为基础。应用启动、登录布局、后台布局、标签页、表单适配、Pinia 和动态菜单均使用 Vben。登录使用 Laravel Sanctum 的同域会话，刷新时读取 `/api/v1/session` 恢复身份。工作台地址为 `/admin/#/workspace`，管理员管理账号和授权范围的地址为 `/admin/#/accounts` 和 `/admin/#/scopes`。

新增后台页面放在 [业务页面目录](./frontend/apps/web-antd/src/views/wms)，并在[业务路由](./frontend/apps/web-antd/src/router/routes/modules/wms.ts)登记菜单和所需角色。接口访问由 Laravel 校验。上游框架包在 `frontend/packages/`，构建配置在 `frontend/internal/`，保留[上游 MIT 许可证](./frontend/LICENSE)。PDA 在同一个 pnpm 工作区单独构建。

## 基础资料

管理员登录电脑后台后，从 **基础资料** 进入仓库、库区、货位、商品或货主管理。点击列表中的编码查看详情，点击“编辑”修改档案。

- 建仓时可以先留空暂存库位。建立本仓的库区和暂存货位，指定收货或出库用途，再回仓库档案设置两个默认货位。
- 先建货主，再在该货主下建商品。5 kg 袋装大米可以用 `BAG` 作为基本单位，主条码保留前导零。同一条码可以出现在不同货主下，同一货主下的有效条码须唯一。
- 收发暂存位、持有库存或关联未完成作业的档案在停用时会提示原因。仓库与货主的服务关系继续在“授权范围”登记。

### 原型联调数据

在本地开发库执行以下命令，补齐青禾原型的仓库、货主、库区、货位和商品样例。脚本按业务编码复用已有档案，可重复运行。

```sh
docker compose --env-file backend/.env exec api php artisan db:seed --class=PrototypeMasterDataSeeder
```

在“商品管理”按货主 `QHSU` 查询条码 `6928848100101` 和 `6928848000101`，分别对应 `A001`（EA）和 `QHSU-RICE-5KG`（BAG）。广州仓用 `STAGE-IN-01`、`STAGE-OUT-01` 测试收发暂存位。测试工作范围为广州仓的青穗、河谷龙及华中仓的青禾自营。库存和业务单据由后续作业产生。

## 后台账号及授权

新环境迁移后，用终端创建首个系统管理员，按提示输入密码。

```sh
docker compose --env-file backend/.env exec api php artisan wms:create-admin admin@example.com
```

登录电脑后台后，在 **授权范围 → 登记货主仓** 录入仓库、货主的编码和名称，再到 **账号管理 → 新增账号** 设置邮箱、初始密码，选择货主仓和岗位，点击“添加授权”后保存。已有账号支持修改授权、重置密码和停用。人员授权变更后，旧会话下次访问受保护接口时需要重新登录。

| 身份 | 有效范围和权限 |
|---|---|
| 系统管理员 | 管理后台账号与货主仓，访问启用的货主仓 |
| 仓管员 | 在授权的货主仓查看和作业 |
| 仓库主管 | 在授权的货主仓查看、作业和审批 |
| 货主只读 | 仅查看授权的货主仓 |

内部作业接口应在同域会话组中复用 StaffSession。用单据实际归属的仓、货主执行 WorkspaceAccess 或 Gate 校验；作业用 `warehouse-operate`，审批用 `warehouse-approve`。权限验收测试在已迁移的独立 PostgreSQL 测试库上执行 `DB_CONNECTION=pgsql DB_DATABASE=<测试库名> php artisan test`。

## 目录和接口

| 路径 | 用途 |
|---|---|
| `backend/app/Modules/` | 预留身份、基础资料、入库、出库、库存、退货、上游对接七个业务模块 |
| `backend/routes/staff.php` | 内部 API，连通性检查 GET /api/v1/status |
| `backend/routes/integration.php` | 上游 API，连通性检查 GET /integration/v1/status |
| `frontend/apps/web-antd/src/`、`frontend/apps/pda/` | 后台及手持端各自的 Vue 入口、路由和页面 |
| `frontend/shared/` | 两端共用的作业接口连通性检查 |
| [contracts/openapi.yaml](./contracts/openapi.yaml) | 当前可调用接口和返回结构 |

连通性接口为公开只读探针，仅返回服务、入口和响应状态。Laravel 已配置 Sanctum 的 SPA 中间件，电脑后台使用同域 Cookie 会话及 CSRF 保护，支持系统管理员和按货主仓分配的岗位。上游机器凭证与库存作业随各业务模块接入。当前迁移包含用户、会话、缓存、队列及首批 WMS 业务表。基础设置、入库收货、上架、库存余额与流水的落库顺序见[数据库表设计](./doc/青禾WMS-一期数据库表设计.md)。业务迁移和数据库验收用 PostgreSQL 17。

## 验证

```sh
docker compose --env-file backend/.env exec api php artisan test
docker compose --env-file backend/.env exec api php artisan migrate:status
(cd frontend && pnpm build)
```

在系统管理员登录后台或打开 PDA 首页后应看到“作业接口 · 已连接”。在仓库后台的“扫码枪检测”中连续输入同一条码两次并分别按回车，页面应显示“第 2 次扫码”。关闭页面后检测记录自动清空。

架构与库存记账口径见[一期项目架构](./doc/青禾WMS-一期项目架构设计.md)和[一期数据库表设计](./doc/青禾WMS-一期数据库表设计.md)。
