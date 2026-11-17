<template>
  <div>
    <h1 class="section-title">内容与隐私说明</h1>
    <p class="section-subtitle">我们收集什么、怎么用、哪些内容会离开本站</p>

    <div class="pv-container">
      <div class="pv-note">
        <strong>诚实声明</strong>：本页只描述本站<strong>实际</strong>如何运作，不做超出实现的法律承诺。
        涉及第三方服务商的数据用途与保留期，<strong>以各服务商条款为准</strong>，本站不作承诺。
        最后更新：{{ UPDATED }}。
      </div>

      <nav class="pv-toc" aria-label="目录">
        <button
          v-for="(t, i) in TOC"
          :key="i"
          type="button"
          class="pv-toc-link"
          @click="goTo(i + 1)"
        >{{ t }}</button>
      </nav>

      <!-- 1 -->
      <section id="s1" class="pv-section">
        <h2>一、适用范围、运营者与联系方式</h2>
        <ul class="pv-list">
          <li><strong>适用范围</strong>：本说明适用于本站（{{ SITE }}）的浏览、注册登录、投稿、评论互动、智能客服、小游戏等全部功能。</li>
          <li><strong>运营者</strong>：{{ OPERATOR }}（个人开发者运营的小型创作展示站点，备案号 {{ ICP }}）。</li>
          <li>
            <strong>联系方式</strong>：站内
            <RouterLink to="/contact">联系我们</RouterLink>
            页公示的邮箱与反馈表单（该表单是行使本页所述全部权利、以及投诉举报的统一入口）。
          </li>
          <li><strong>生效与更新</strong>：本说明自 {{ UPDATED }} 起生效；实质性变更会在「更新日志」中记录（见第十三节）。</li>
        </ul>
      </section>

      <!-- 2 -->
      <section id="s2" class="pv-section">
        <h2>二、我们收集哪些信息、用于什么</h2>
        <p class="pv-lead">
          我们只收集为提供本站功能所必需的信息，<strong>不收集与服务无关的信息</strong>。逐项如下：
        </p>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>类别</th><th>具体内容</th><th>目的</th><th>不提供的后果</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>账号信息</td>
                <td>邮箱、昵称、头像、简介；密码以 <span class="mono">bcrypt</span> 单向哈希存储，<strong>本站不保存明文密码</strong></td>
                <td>注册登录、找回密码、站内通知、作者信息展示</td>
                <td>无法注册、无法登录，因而无法投稿</td>
              </tr>
              <tr>
                <td>投稿内容</td>
                <td>标题、说明文字、图片、附件（源文件 / 工程包）、分类与标签</td>
                <td>安全审核与上架展示</td>
                <td>无法投稿</td>
              </tr>
              <tr>
                <td>互动内容</td>
                <td>评论正文、点赞与收藏、站内通知</td>
                <td>社区功能与消息提醒</td>
                <td>无法评论、点赞、收藏</td>
              </tr>
              <tr>
                <td>反馈信息</td>
                <td>你在「联系我们」反馈表单里填写的<strong>反馈正文</strong>与<strong>用于回复的邮箱或手机号</strong></td>
                <td>回复你的问题、处理你的请求</td>
                <td>无法得到答复</td>
              </tr>
              <tr>
                <td>访问日志</td>
                <td>IP、浏览器标识（User-Agent）、访问路径与时间</td>
                <td>站点统计、故障排查、防止滥用与攻击</td>
                <td>不影响使用</td>
              </tr>
              <tr>
                <td>AI 用量记录</td>
                <td>只记录长度、耗时、成功与否、场景名、随机会话号等<strong>度量指标</strong></td>
                <td>成本与可用性监控</td>
                <td>不影响使用；<strong>其中不含对话正文</strong></td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="pv-lead pv-lead--quiet">
          本站<strong>不收集</strong>身份证件号、人脸/指纹等生物识别信息、精确位置、通讯录、短信、通话记录、银行卡与支付信息，
          也不接入第三方统计、广告或用户画像脚本。
        </p>
      </section>

      <!-- 3 -->
      <section id="s3" class="pv-section">
        <h2>三、内容会离开本站吗（逐条清单）</h2>
        <p class="pv-lead">
          本站使用了 AI 能力（安全审核、文案助手、智能客服）。下表逐条说明各类内容<strong>在哪处理</strong>、<strong>会不会离开本站</strong>。
        </p>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>内容</th><th>怎么处理</th><th>是否离开本站</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>投稿文字</td>
                <td>站内敏感词比对 + AI 语义审核</td>
                <td class="pv-out">会：文字会发送给 AI 服务商</td>
              </tr>
              <tr>
                <td>投稿图片（默认）</td>
                <td>服务器本地完成：感知哈希比对、内嵌文本检查、本机文字识别（OCR）</td>
                <td class="pv-in">不会：全程在本站服务器本地</td>
              </tr>
              <tr>
                <td>投稿图片（管理员识图）</td>
                <td>管理员在审核详情点击「生成简介 / 标签」时，图片才随请求上传</td>
                <td class="pv-out">
                  会：图片会上传至<strong>第三方 AI 服务商</strong>处理（每次最多 3 张、单张不超过 4MB）；
                  <strong>该动作由人工点击触发，不会自动发生</strong>
                </td>
              </tr>
              <tr>
                <td>智能客服提问</td>
                <td>文字先经站内自建知识库检索，再由 AI 生成回答</td>
                <td class="pv-out">会：文字会发送给 AI 服务商（仅文字）</td>
              </tr>
              <tr>
                <td>客服里拖入的图片</td>
                <td><strong>只在你的浏览器本地</strong>分析尺寸、比例、清晰度，作为线索并入提问文字</td>
                <td class="pv-in">不会：图片不上传、不发送给视觉模型</td>
              </tr>
              <tr>
                <td>语音提问</td>
                <td>使用浏览器原生语音识别（Web Speech API）转成文字</td>
                <td class="pv-out">音频由<strong>浏览器厂商的语音服务</strong>处理，本站不接收音频文件</td>
              </tr>
              <tr>
                <td>语音播报</td>
                <td>浏览器本地语音合成</td>
                <td class="pv-in">不会</td>
              </tr>
              <tr>
                <td>浏览、检索、小游戏</td>
                <td>站内完成</td>
                <td class="pv-in">不会</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="pv-lead pv-lead--quiet">
          补充：AI 生成的简介、标签、文案等建议<strong>不会自动写入</strong>你的内容，必须由管理员点击「采纳」才会生效，并留有 AI 参与标记。
        </p>
      </section>

      <!-- 4 -->
      <section id="s4" class="pv-section">
        <h2>四、向第三方提供的个人信息清单</h2>
        <p class="pv-lead">
          除下列情形外，本站不向任何第三方提供你的个人信息；<strong>不向第三方出售、出租个人信息，也不用于第三方营销</strong>。
        </p>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>接收方</th><th>提供什么</th><th>目的</th><th>触发条件</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>AI 服务商（阿里云百炼 / 通义千问，以及备用服务 DeepSeek）</td>
                <td>投稿文字、客服提问文字；以及<strong>由管理员手动触发识图时的投稿图片</strong></td>
                <td>内容安全审核、生成简介与标签、客服问答</td>
                <td>投稿或提问时自动（仅文字）；图片仅在管理员点击识图时</td>
              </tr>
              <tr>
                <td>浏览器厂商的语音服务</td>
                <td>语音提问的<strong>音频</strong>（由浏览器直接送交，本站不接收）</td>
                <td>语音转文字</td>
                <td>你主动点击语音输入时</td>
              </tr>
              <tr>
                <td>云服务与 CDN 提供商</td>
                <td>访问请求本身（含 IP、User-Agent），作为基础设施的必要中转</td>
                <td>服务器托管、边缘加速与攻击防护</td>
                <td>访问本站任何页面时</td>
              </tr>
              <tr>
                <td>依法有权机关</td>
                <td>依法要求提供的信息</td>
                <td>履行法定协助义务</td>
                <td>收到合法有效的法律文书时</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="pv-lead">
          站内 AI 能力对外统一为本站自研智能体「小筒」：检索、工具调用与回答组织均由本站自建链路完成，
          仅「语义理解」与「文本生成」两步调用上表所列 AI 服务商。发送的内容限于
          <strong>系统提示词、检索到的站点公开内容与你的本次提问</strong>，不含你的账号信息、联系方式或任何后台数据。
        </p>
        <p class="pv-lead">
          <strong>登录用户</strong>的对话会保存为历史（未登录时不保存）：保存内容为你发送的问题、
          小筒的回答与回答引用的来源，用于下次打开助手页时回看。你可以随时在助手页删除单个会话，
          超过 <strong>90 天</strong>的记录会由清理脚本自动删除。
        </p>
        <p class="pv-lead">
          就「是否会将你的内容用于模型训练」这一点，两家服务商的条款承诺<strong>并不相同</strong>。
          本站于 <strong>2026-10-15</strong> 核对其官方公开条款，如实转述如下：
        </p>
        <ul class="pv-list">
          <li>
            <strong>阿里云百炼（通义千问）</strong>：官方承诺「<strong>绝不会将您的数据用于模型训练</strong>」，
            同时载明会依据法律法规要求<strong>存储</strong>调用过程中产生的数据（该承诺适用于按量付费方式，本站即属此方式）。
          </li>
          <li>
            <strong>DeepSeek</strong>：<strong>未作出「不用于训练」的承诺</strong>。其隐私政策载明，
            在经安全加密技术处理和去标识化的前提下，<strong>可能会</strong>将服务所收集的输入及对应输出
            用于其模型训练与服务优化；其给出的退出方式是在其自身产品内关闭相应开关。
          </li>
        </ul>
        <p class="pv-lead pv-lead--quiet">
          以上仅为对服务商公开条款的如实转述，<strong>不构成本站的承诺</strong>；其具体数据用途与保留期以各服务商最新条款为准。
          如你对此有疑问，可通过「联系我们」告知，我们可以为你<strong>改用纯人工审核</strong>（即不将内容发送给 AI 服务商）。
        </p>
      </section>

      <!-- 5 -->
      <section id="s5" class="pv-section">
        <h2>五、保存期限与到期处理</h2>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>类别</th><th>保存期限</th><th>到期处理</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>投稿（含图片与附件）</td>
                <td>上架期间持续保存；下架 / 驳回 / 主动删除后进入回收站，最长 <strong>30 天</strong></td>
                <td>回收站内 <strong>15 天</strong>可自行恢复；超过 30 天<strong>彻底删除</strong>（含服务器上的物理文件）</td>
              </tr>
              <tr>
                <td>账号信息</td>
                <td>账号存续期间；注销后删除或匿名化</td>
                <td>见第九节「你的权利」</td>
              </tr>
              <tr>
                <td>访问日志</td>
                <td>默认 <strong>90 天</strong>（后台可按需调整）</td>
                <td>由管理员按保留期在后台执行清理（非自动）</td>
              </tr>
              <tr>
                <td>后台操作日志</td>
                <td>默认 <strong>90 天</strong>（后台可按需调整）</td>
                <td>由管理员按保留期在后台执行清理（非自动）</td>
              </tr>
              <tr>
                <td>邮件发送日志</td>
                <td>默认 <strong>90 天</strong>（后台可按需调整）</td>
                <td>由管理员按保留期在后台执行清理（非自动）</td>
              </tr>
              <tr>
                <td>邮箱验证 / 找回令牌</td>
                <td>过期后保留 <strong>7 天</strong>（仅用于排查）</td>
                <td>每日自动清理</td>
              </tr>
              <tr>
                <td>AI 用量记录</td>
                <td>用语趋势统计所需期间，<strong>不含对话正文</strong></td>
                <td>到期或不再需要时清理</td>
              </tr>
              <tr>
                <td>小筒对话历史（仅登录用户）</td>
                <td>保留 <strong>90 天</strong>，或由你主动删除</td>
                <td>删除会话时立即清除消息；到期由清理脚本删除</td>
              </tr>
              <tr>
                <td>服务端日志文件</td>
                <td>按体积轮转，保留最近 <strong>5</strong> 个备份</td>
                <td>自动覆盖最旧备份</td>
              </tr>
            </tbody>
          </table>
        </div>
        <p class="pv-lead pv-lead--quiet">
          确因统计需要而难以预先确定具体期限的（如 AI 用量的汇总趋势），我们的确定方法是：
          <strong>以实现该统计目的所必需的最短期间为限，并在不再需要时清理</strong>；
          匿名对话正文与未选择保存的内容不在此列。
        </p>
      </section>

      <!-- 6 -->
      <section id="s6" class="pv-section">
        <h2>六、我们如何保护信息安全</h2>
        <ul class="pv-list">
          <li>密码使用 <span class="mono">bcrypt</span> 单向哈希存储，任何情况下都不保存、不显示明文密码。</li>
          <li>后台按<strong>模块级权限</strong>细分（含只读观察者角色）。对只读观察者，手机号、邮箱、IP 等隐私字段在<strong>服务端统一脱敏为 <span class="mono">****</span></strong> 后才返回；管理员账号按需可见必要字段，且所有后台操作均留有审计日志。</li>
          <li>AI 密钥等敏感配置<strong>不入代码仓库</strong>，仅以独立本地文件保存在服务器并限制文件权限。</li>
          <li>全站 HTTPS 传输；对上传文件做白名单校验（类型、体积、路径穿越防护）。</li>
          <li>数据库定期备份；后台破坏性操作有审计日志，可追溯。</li>
          <li>AI 不具备业务写权限：AI 只产出建议与线索，写入与处置必须由人工执行（见第八节）。</li>
        </ul>
        <p class="pv-lead pv-lead--quiet">
          需要说明的是：本站由个人开发者独立运营，安全防护按「合理可行」标准实施，
          <strong>无法承诺绝对安全</strong>。若发生个人信息泄漏等安全事件，我们会通过站内公告告知影响范围与处置措施。
        </p>
      </section>

      <!-- 7 -->
      <section id="s7" class="pv-section">
        <h2>七、我们不做什么</h2>
        <ul class="pv-list">
          <li>不把 AI 对话正文落库（<span class="mono">ai_usage</span> 只存度量指标，存不下你说了什么）。</li>
          <li>不收集与服务无关的个人信息，不接入第三方统计、广告或用户画像脚本。</li>
          <li>不向第三方出售、出租个人信息，也不用于第三方营销推广。</li>
          <li>不处理生物识别、医疗健康、金融账户、精确位置等敏感个人信息；本站<strong>不面向不满 14 周岁儿童</strong>，也<strong>不会有意收集</strong>其个人信息，若发现有此类信息将尽快删除。</li>
          <li>不让 AI 结论直接决定账号处置（见第八节）。</li>
        </ul>
      </section>

      <!-- 8 -->
      <section id="s8" class="pv-section">
        <h2>八、自动化决策与人工复核</h2>
        <ul class="pv-list">
          <li>AI 对投稿的作用是<strong>给出判定与线索</strong>（敏感词命中、历史违规图片相似度、图片文字线索等），
            <strong>不进行仅由自动化决策作出、且对你有重大影响的处置</strong>。</li>
          <li>投稿的<strong>放行与驳回由人工执行</strong>；带图投稿一律进入人工复核。AI 结论不直接写入你的内容，也不能自行删改。</li>
          <li>如果你认为某次审核结论有误，可通过「联系我们」要求<strong>人工复核</strong>，我们会说明该结论的依据。</li>
        </ul>
      </section>

      <!-- 9 -->
      <section id="s9" class="pv-section">
        <h2>九、你的权利、投诉与举报</h2>
        <p class="pv-lead">
          你可以对本站持有的你的个人信息行使下列权利。请通过
          <RouterLink to="/contact">联系我们</RouterLink>
          页（邮箱或反馈表单）提出，并说明你要行使的权利与相关内容的标题或链接；为保护你的信息，我们可能需要先核实你的身份。
        </p>
        <div class="pv-table-wrap">
          <table class="pv-table">
            <thead>
              <tr><th>权利</th><th>你可以做什么</th><th>本站的处理方式</th></tr>
            </thead>
            <tbody>
              <tr>
                <td>查阅、复制</td>
                <td>查看我们在站内保存的与你相关的信息</td>
                <td>个人中心可直接查看账号资料与投稿记录；其余请来信</td>
              </tr>
              <tr>
                <td>更正、补充</td>
                <td>修改昵称、头像、简介等资料</td>
                <td>个人中心可自助修改；投稿内容可编辑后重新提交审核</td>
              </tr>
              <tr>
                <td>删除</td>
                <td>删除投稿、评论等内容</td>
                <td>站内可自助删除：进入回收站后 <strong>15 天</strong>内可自行恢复，超过 30 天彻底清除；其余请来信</td>
              </tr>
              <tr>
                <td>撤回同意、限制处理</td>
                <td>要求我们停止将内容发送给 AI 服务商、或限制特定处理</td>
                <td>我们会改用纯人工审核（见第四节）</td>
              </tr>
              <tr>
                <td>注销账号</td>
                <td>注销你的账号</td>
                <td>目前<strong>需通过来信申请</strong>（站内暂未开放自助注销）；我们将删除或匿名化你的个人信息，法律法规要求留存的除外</td>
              </tr>
            </tbody>
          </table>
        </div>
        <ul class="pv-list">
          <li>
            <strong>投诉与举报</strong>：对违法有害内容、或对本站个人信息处理有异议，
            可通过<RouterLink to="/complaint">版权与内容投诉</RouterLink>或「联系我们」提交；
            投诉请写明涉及的内容链接与理由，我们承诺 <strong>48 小时内首次响应</strong>。
          </li>
          <li>
            <strong>反馈时限</strong>：我们一般在 <strong>15 个工作日</strong>内答复；
            情况复杂的会先告知你预计时间。你也可在来信中要求<strong>加急</strong>，我们会尽量优先处理。
          </li>
        </ul>
      </section>

      <!-- 10 -->
      <section id="s10" class="pv-section">
        <h2>十、未成年人</h2>
        <ul class="pv-list">
          <li>本站面向一般公众，<strong>不面向不满 14 周岁的儿童</strong>，也不会有意收集其个人信息。</li>
          <li>若你是未成年人的父母或其他监护人，发现未成年人未经你同意向本站提交了个人信息，请通过「联系我们」告知，我们会<strong>尽快删除</strong>。</li>
          <li>未满 18 周岁的使用者请在监护人指导下使用本站，并请注意：AI 生成内容仅供<strong>参考</strong>，不构成专业意见，请勿过度依赖或沉迷。</li>
        </ul>
      </section>

      <!-- 11 -->
      <section id="s11" class="pv-section">
        <h2>十一、AI 生成内容的标识</h2>
        <p class="pv-lead">
          本站对 AI 生成或 AI 参与生成的内容设有<strong>显式标识</strong>（前台可见的 AI 标记组件），
          并在后台对该内容留有 AI 参与的追溯记录，便于识别与核查。标识不因内容的复制、转发而被有意去除。
        </p>
      </section>

      <!-- 12 -->
      <section id="s12" class="pv-section">
        <h2>十二、Cookie 与浏览器本地存储</h2>
        <ul class="pv-list">
          <li><strong>localStorage</strong>：登录凭证、访客标识、主题偏好、小游戏记录、客服窗口位置、每日一筒抽签记录。</li>
          <li><strong>sessionStorage</strong>：本次会话的 AI 会话号（随机不透明标识，不含你的身份，也不含对话正文）。</li>
          <li><strong>Cookie</strong>：本站<strong>不使用第三方 Cookie</strong>，也不用于跨站追踪或广告投放。</li>
          <li>清空浏览器存储会退出登录并丢失本地个性化设置，但不影响正常浏览。</li>
        </ul>
      </section>

      <!-- 13 -->
      <section id="s13" class="pv-section">
        <h2>十三、本说明的变更</h2>
        <ul class="pv-list">
          <li>本说明如有实质性变更（例如<strong>新接入一家 AI 或云服务商、新增一类内容外发场景、调整保存期限</strong>），
            我们会同步更新本页日期与内容，并在「更新日志」中记录变更要点。</li>
          <li>涉及处理目的、方式、种类变更的，若已超出你原先同意的范围，我们会重新征求你的同意。</li>
          <li>本说明的最终解释以本页当前版本为准。</li>
        </ul>
      </section>
    </div>
  </div>
</template>

<script setup lang="ts">
// 只描述实际做法；变更时同步改这里与「更新日志」
const UPDATED = '2026-10-15'
const SITE = 'luoteng.top（含测试站 test.luoteng.top）'
const OPERATOR = '陆筒工作室 / Luto Share'
const ICP = '黔ICP备2025046386号-2'

const TOC = [
  '适用范围、运营者与联系方式',
  '我们收集哪些信息、用于什么',
  '内容会离开本站吗（逐条清单）',
  '向第三方提供的个人信息清单',
  '保存期限与到期处理',
  '我们如何保护信息安全',
  '我们不做什么',
  '自动化决策与人工复核',
  '你的权利、投诉与举报',
  '未成年人',
  'AI 生成内容的标识',
  'Cookie 与浏览器本地存储',
  '本说明的变更'
]

// 目录跳转用 scrollIntoView，不用 href="#sN"：
// 本站为 createWebHistory，路由的 scrollBehavior 恒返回 { top: 0 }，
// 纯 hash 变化会被当作一次导航处理，点目录会「跳回页面顶部」而不是滚到该节。
function goTo(n: number) {
  const el = document.getElementById('s' + n)
  if (el) el.scrollIntoView({ behavior: 'smooth', block: 'start' })
}
</script>

<style scoped>
.pv-container {
  max-width: 900px;
  margin: 0 auto;
  padding: 0 1rem 3rem;
}

.pv-note {
  background: var(--surface);
  border: 1px solid var(--line);
  border-left: 3px solid var(--accent);
  border-radius: var(--radius);
  padding: 0.9rem 1.1rem;
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.75;
  margin-bottom: 1.2rem;
}

.pv-note strong {
  color: var(--text);
}

.pv-toc {
  display: flex;
  flex-wrap: wrap;
  gap: 6px 14px;
  padding: 0.8rem 1rem;
  margin-bottom: 2rem;
  border: 1px dashed var(--line-strong, var(--line));
  border-radius: var(--radius);
  font-size: 0.82rem;
}

.pv-toc-link {
  padding: 0;
  border: 0;
  background: none;
  font: inherit;
  color: var(--text-dim);
  cursor: pointer;
  text-align: left;
}

.pv-toc-link:hover {
  color: var(--accent);
  text-decoration: underline;
}

.pv-section {
  margin-bottom: 2.2rem;
  scroll-margin-top: 80px;
}

.pv-section h2 {
  font-size: 1.05rem;
  color: var(--text);
  margin-bottom: 0.75rem;
  padding-bottom: 0.4rem;
  border-bottom: 1px solid var(--line);
}

.pv-lead {
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.8;
  margin-bottom: 0.9rem;
}

.pv-lead--quiet {
  margin-top: 0.9rem;
  margin-bottom: 0;
  opacity: 0.85;
}

.pv-table-wrap {
  overflow-x: auto;
}

.pv-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 0.88rem;
  line-height: 1.7;
}

.pv-table th,
.pv-table td {
  border: 1px solid var(--line);
  padding: 0.6rem 0.75rem;
  text-align: left;
  vertical-align: top;
  color: var(--text-dim);
}

.pv-table th {
  background: var(--surface-hover);
  color: var(--text);
  font-weight: 600;
  white-space: nowrap;
}

.pv-table td:first-child {
  color: var(--text);
}

.pv-in {
  color: var(--text) !important;
}

.pv-out {
  color: var(--accent) !important;
}

.pv-list {
  margin: 0;
  padding-left: 1.2rem;
  color: var(--text-dim);
  font-size: 0.9rem;
  line-height: 1.9;
}

.pv-list a {
  color: var(--accent);
  text-decoration: none;
}

.pv-list a:hover {
  text-decoration: underline;
}

.mono {
  font-family: var(--font-mono);
  font-size: 0.86em;
  color: var(--text);
}

@media (max-width: 768px) {
  .pv-table {
    font-size: 0.82rem;
  }

  .pv-table td:first-child {
    white-space: normal;
  }

  .pv-toc {
    font-size: 0.78rem;
  }
}
</style>
