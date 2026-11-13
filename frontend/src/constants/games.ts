// 游戏中心清单
// - lb：提交账号月度榜时使用的服务端游戏名（/api/leaderboard.php 白名单）
// - 已 Vue 化的游戏（snake / tictactoe / tetris）通过 GamePlayer 动态加载组件
// - 开源引入的静态游戏（game2048 / bubbles）通过 iframe 加载，url 指向各自的 index.html
// - 麻将（MAHJONG）走独立 Vue 路由

export interface GameItem {
  id: string
  name: string
  icon: string
  description: string
  category: string
  /** 服务端榜单游戏名（/api/leaderboard.php 白名单） */
  lb: string
  /** 仅静态游戏：iframe 加载的 index.html 路径 */
  url?: string
}

export const GAMES: GameItem[] = [
  {
    id: 'snake',
    name: '贪吃蛇',
    icon: '🐍',
    description: '控制蛇吃食物变长，避免撞墙或自己',
    category: '休闲',
    lb: 'snake'
  },
  {
    id: 'tictactoe',
    name: '井字棋',
    icon: '⭕',
    description: '两人轮流下棋，先连成一线获胜',
    category: '益智',
    lb: 'tictactoe'
  },
  {
    id: 'tetris',
    name: '俄罗斯方块',
    icon: '🧩',
    description: '旋转下落方块，填满一行消除',
    category: '益智',
    lb: 'tetris'
  },
  {
    id: 'game2048',
    name: '2048',
    icon: '🔢',
    description: '滑动合并相同数字，直到得到2048（开源迁移）',
    category: '益智',
    lb: '2048',
    url: '/pages/games/game2048/index.html'
  },
  {
    id: 'bubbles',
    name: '泡泡龙',
    icon: '🫧',
    description: '安静无失败的泡泡消除，休闲解压（开源迁移）',
    category: '休闲',
    lb: 'bubbles',
    url: '/pages/games/bubbles/index.html'
  }
]

export const MAHJONG: GameItem = {
  id: 'mahjong',
  name: '一键麻将',
  icon: '🀄',
  description: '贵阳捉鸡·多规则玩法',
  category: '特色',
  lb: 'mahjong'
}

export const GAME_IDS: string[] = [...GAMES.map(g => g.id), MAHJONG.id]
export const LB_GAME_IDS: string[] = [...GAMES.map(g => g.lb), MAHJONG.lb]
