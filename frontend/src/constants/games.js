export const GAMES = [
  { id: 'snake', name: '贪吃蛇', icon: '🐍', description: '控制蛇吃食物变长，避免撞墙或自己', category: '休闲' },
  { id: 'tetris', name: '俄罗斯方块', icon: '🧩', description: '旋转下落方块，填满一行消除', category: '益智' },
  { id: 'tictactoe', name: '井字棋', icon: '⭕', description: '两人轮流下棋，先连成一线获胜', category: '益智' },
  { id: 'breakout', name: '打砖块', icon: '🎯', description: '移动挡板反弹球，打碎所有砖块', category: '动作' },
  { id: 'game2048', name: '2048', icon: '🔢', description: '滑动合并相同数字，直到得到2048', category: '益智' },
  { id: 'flappybird', name: 'Flappy Bird', icon: '🐦', description: '点击让小鸟飞起，避开管道', category: '动作' },
  { id: 'numberguess', name: '猜数字', icon: '🔍', description: '猜1-100之间的数，提示高低', category: '益智' },
  { id: 'memorymatch', name: '记忆翻牌', icon: '🎴', description: '翻开卡片找相同图案，限时匹配', category: '益智' },
  { id: 'pacman', name: '吃豆人', icon: '👾', description: '控制角色吃点，避开敌人', category: '动作' },
  { id: 'pong', name: '弹球', icon: '🏓', description: '两人或人机对打，用挡板回球', category: '动作' },
  { id: 'minesweeper', name: '扫雷', icon: '💣', description: '点击格子，避开地雷，标记可疑区', category: '益智' },
  { id: 'jumpgame', name: '跳一跳', icon: '🦘', description: '点击蓄力跳到下一个平台', category: '动作' },
  { id: 'mazerunner', name: '迷宫', icon: '🌀', description: '用方向键走出迷宫', category: '益智' },
  { id: 'racer', name: '赛车', icon: '🏎️', description: '控制小车避开障碍或收集金币', category: '动作' },
  { id: 'spaceshooter', name: '太空射击', icon: '🚀', description: '控制飞船射击敌人', category: '动作' },
  { id: 'fruitcatcher', name: '接水果', icon: '🍎', description: '移动篮子接下落水果', category: '休闲' },
  { id: 'slidingpuzzle', name: '拼图游戏', icon: '🧩', description: '拖动方块还原图片', category: '益智' },
  { id: 'watersort', name: '倒水谜题', icon: '🧪', description: '将同色液体倒入同一试管', category: '益智' },
  { id: 'rhythmtap', name: '节奏点击', icon: '🎵', description: '跟随节拍点击出现的圆圈', category: '休闲' }
]

export const MAHJONG = {
  id: 'mahjong',
  name: '一键麻将',
  icon: '🀄',
  description: '贵阳捉鸡·多规则玩法',
  category: '特色'
}

export const GAME_IDS = [...GAMES.map(g => g.id), MAHJONG.id]
