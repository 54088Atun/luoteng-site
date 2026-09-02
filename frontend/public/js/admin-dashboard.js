// 管理后台 - 数据概览模块
// 依赖: admin-core.js（toast / roleName / maskName / esc / actionName / animateCount 由本文件定义）

async function loadDashboard() {
    const r = await api('/admin/dashboard.php');
    if (!r.ok) return;
    const d = r.data;
    animateCount('statUsers', d.stats.total_users);
    animateCount('statAdmins', d.stats.admin_count);
    animateCount('statVisits', d.stats.total_visits);
    animateCount('statToday', d.stats.today_visits);
    animateCount('statArtworks', d.stats.total_artworks);
    animateCount('statComments', d.stats.total_comments);

    document.getElementById('recentUsers').innerHTML = d.recent_users.map(u => `
        <tr><td>${maskName(u.nickname)}</td><td>${maskName(u.username)}</td><td><span class="tag tag-${u.role==='super_admin'?'super':u.role==='admin'?'admin':u.role==='observer'?'observer':'user'}">${roleName(u.role)}</span></td><td>${u.created_at}</td></tr>
    `).join('');

    document.getElementById('recentVisits').innerHTML = d.recent_visits.map(v => `
        <tr><td>${maskName(v.nickname)}</td><td>${esc(v.page_name)}</td><td>${v.visited_at}</td></tr>
    `).join('');

    document.getElementById('recentLogs').innerHTML = d.recent_logs.map(l => `
        <tr><td>${esc(l.admin_name)}</td><td>${actionName(l.action)}</td><td>${l.created_at}</td></tr>
    `).join('');

    // ECharts 图表
    renderRoleChart(d.role_dist);
    renderDailyChart(d.daily_visits);
}

function renderRoleChart(roleDist) {
    if (typeof echarts === 'undefined') return;
    var dom = document.getElementById('chartRole');
    if (!dom) return;
    var chart = echarts.init(dom);
    var names = roleDist.map(function(r) { return roleName(r.role); });
    var data = roleDist.map(function(r) { return { name: roleName(r.role), value: parseInt(r.cnt) }; });
    chart.setOption({
        tooltip: { trigger: 'item' },
        legend: { bottom: 0, textStyle: { color: '#aaa' } },
        color: ['#8CB4C5', '#3498db', '#27ae60', '#f39c12', '#9b59b6'],
        series: [{
            type: 'pie',
            radius: ['45%', '72%'],
            center: ['50%', '46%'],
            avoidLabelOverlap: false,
            itemStyle: { borderRadius: 4, borderColor: 'transparent', borderWidth: 3 },
            label: { color: '#ccc', fontSize: 13 },
            emphasis: { scaleSize: 10 },
            data: data
        }]
    });
    window.addEventListener('resize', function() { chart.resize(); });
}

function renderDailyChart(dailyVisits) {
    if (typeof echarts === 'undefined') return;
    var dom = document.getElementById('chartDaily');
    if (!dom) return;
    var chart = echarts.init(dom);
    var dates = dailyVisits.map(function(v) { return v.date.substring(5); });
    var values = dailyVisits.map(function(v) { return parseInt(v.cnt); });
    chart.setOption({
        tooltip: { trigger: 'axis' },
        grid: { left: '3%', right: '4%', bottom: '10%', top: '8%', containLabel: true },
        xAxis: {
            type: 'category', boundaryGap: false,
            data: dates,
            axisLine: { lineStyle: { color: '#444' } },
            axisLabel: { color: '#999' }
        },
        yAxis: {
            type: 'value', minInterval: 1,
            axisLabel: { color: '#999' },
            splitLine: { lineStyle: { color: '#2a2a2a' } }
        },
        series: [{
            type: 'line',
            smooth: true,
            symbol: 'circle',
            symbolSize: 8,
            data: values,
            lineStyle: { width: 3, color: new echarts.graphic.LinearGradient(0,0,1,0,[
                {offset:0, color:'#27ae60'},{offset:1, color:'#3498db'}
            ])},
            itemStyle: { color: '#3498db' },
            areaStyle: {
                color: new echarts.graphic.LinearGradient(0,0,0,1,[
                    {offset:0, color:'rgba(39,174,96,0.35)'},
                    {offset:1, color:'rgba(39,174,96,0.02)'}
                ])
            }
        }]
    });
    window.addEventListener('resize', function() { chart.resize(); });
}

function animateCount(id, target) {
    var el = document.getElementById(id);
    if (!el) return;
    var current = 0;
    var step = Math.max(1, Math.floor(target / 40));
    var timer = setInterval(function() {
        current += step;
        if (current >= target) { current = target; clearInterval(timer); }
        el.textContent = current;
    }, 25);
}
