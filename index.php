<!DOCTYPE html>
<html lang="fr">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>🎯 Word Sync - Jeu Multijoueur</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <script crossorigin src="https://unpkg.com/react@18/umd/react.production.min.js"></script>
  <script crossorigin src="https://unpkg.com/react-dom@18/umd/react-dom.production.min.js"></script>
  <style>
    @keyframes pulse {
      0%, 100% { opacity: 1; }
      50% { opacity: 0.5; }
    }
    .pulse-anim { animation: pulse 2s ease-in-out infinite; }
  </style>
</head>
<body>
  <div id="app"></div>

  <script type="text/babel" data-type="module">
    const { createElement: h, useState, useEffect, useRef } = React;

    function App() {
      const [gameState, setGameState] = useState('lobby');
      const [roomCode, setRoomCode] = useState('');
      const [playerName, setPlayerName] = useState('');
      const [currentRoom, setCurrentRoom] = useState(null);
      const [players, setPlayers] = useState([]);
      const [timeLeft, setTimeLeft] = useState(20);
      const [currentWord, setCurrentWord] = useState('');
      const [roundWords, setRoundWords] = useState([]);
      const [roundNumber, setRoundNumber] = useState(0);
      const [isHost, setIsHost] = useState(false);
      const [copied, setCopied] = useState(false);
      const timerRef = useRef(null);
      const pollRef = useRef(null);

      const storage = window.storage;

      const generateRoomCode = () => {
        return Math.random().toString(36).substring(2, 8).toUpperCase();
      };

      const saveGameData = async (data) => {
        try {
          await storage.set('game_' + data.code, JSON.stringify(data), true);
        } catch (e) {
          console.error('Save error:', e);
        }
      };

      const getGameData = async (code) => {
        try {
          const result = await storage.get('game_' + code, true);
          return result ? JSON.parse(result.value) : null;
        } catch (e) {
          return null;
        }
      };

      const createRoom = async () => {
        if (!playerName.trim()) return;
        
        const code = generateRoomCode();
        const room = {
          code: code,
          host: playerName,
          players: [{ name: playerName, id: Date.now() }],
          state: 'lobby',
          round: 0,
          words: [],
          timestamp: Date.now()
        };
        
        await saveGameData(room);
        setCurrentRoom(room);
        setRoomCode(code);
        setIsHost(true);
        setPlayers(room.players);
        setGameState('lobby');
      };

      const joinRoom = async () => {
        if (!playerName.trim() || !roomCode.trim()) return;
        
        const room = await getGameData(roomCode.toUpperCase());
        if (!room) {
          alert('Salon introuvable !');
          return;
        }

        const newPlayer = { name: playerName, id: Date.now() };
        room.players.push(newPlayer);
        room.timestamp = Date.now();
        await saveGameData(room);
        
        setCurrentRoom(room);
        setPlayers(room.players);
        setGameState('lobby');
      };

      const startGame = async () => {
        if (!isHost) return;
        
        const room = await getGameData(currentRoom.code);
        room.state = 'playing';
        room.round = 1;
        room.words = [];
        room.startTime = Date.now();
        room.timestamp = Date.now();
        await saveGameData(room);
        
        setGameState('playing');
        setRoundNumber(1);
        setTimeLeft(20);
        setCurrentWord('');
        setRoundWords([]);
      };

      const submitWord = async () => {
        if (!currentWord.trim()) return;
        
        const room = await getGameData(currentRoom.code);
        const existingWord = room.words.find(w => w.player === playerName);
        if (existingWord) return;

        room.words.push({
          player: playerName,
          word: currentWord.trim().toLowerCase()
        });
        room.timestamp = Date.now();
        await saveGameData(room);
        
        setRoundWords(room.words);
        setCurrentWord('');
      };

      const checkResults = async () => {
        const room = await getGameData(currentRoom.code);
        const words = room.words;
        
        if (words.length < players.length) return;

        const firstWord = words[0].word;
        const allSame = words.every(w => w.word === firstWord);

        if (allSame) {
          setGameState('victory');
          room.state = 'victory';
          room.timestamp = Date.now();
          await saveGameData(room);
        } else {
          setGameState('results');
          setTimeout(async () => {
            room.round += 1;
            room.words = [];
            room.state = 'playing';
            room.startTime = Date.now();
            room.timestamp = Date.now();
            await saveGameData(room);
            
            setRoundNumber(prev => prev + 1);
            setTimeLeft(20);
            setRoundWords([]);
            setGameState('playing');
          }, 5000);
        }
      };

      const leaveRoom = () => {
        if (pollRef.current) clearInterval(pollRef.current);
        setGameState('lobby');
        setCurrentRoom(null);
        setRoomCode('');
        setPlayers([]);
        setRoundNumber(0);
        setIsHost(false);
      };

      const copyRoomCode = () => {
        navigator.clipboard.writeText(currentRoom.code);
        setCopied(true);
        setTimeout(() => setCopied(false), 2000);
      };

      useEffect(() => {
        if (currentRoom) {
          pollRef.current = setInterval(async () => {
            const room = await getGameData(currentRoom.code);
            if (room) {
              setPlayers(room.players);
              
              if (room.state === 'playing' && gameState === 'lobby') {
                setGameState('playing');
                setRoundNumber(room.round);
                setTimeLeft(20);
              }

              if (room.state === 'playing' && gameState === 'playing') {
                setRoundWords(room.words || []);
                const elapsed = Math.floor((Date.now() - room.startTime) / 1000);
                const remaining = Math.max(0, 20 - elapsed);
                setTimeLeft(remaining);
                
                if (remaining === 0 && isHost) {
                  checkResults();
                }
              }

              if (room.state === 'victory' && gameState !== 'victory') {
                setGameState('victory');
                setRoundWords(room.words);
              }
            }
          }, 500);

          return () => clearInterval(pollRef.current);
        }
      }, [currentRoom, gameState, isHost]);

      if (!currentRoom) {
        return h('div', { className: 'min-h-screen bg-gradient-to-br from-purple-600 via-pink-500 to-orange-400 flex items-center justify-center p-4' },
          h('div', { className: 'bg-white rounded-3xl shadow-2xl p-8 max-w-md w-full' },
            h('div', { className: 'text-center mb-8' },
              h('h1', { className: 'text-4xl font-bold text-gray-800 mb-2' }, '🎯 Word Sync'),
              h('p', { className: 'text-gray-600' }, 'Synchronisez vos esprits !')
            ),
            h('div', { className: 'space-y-4' },
              h('input', {
                type: 'text',
                placeholder: 'Votre nom',
                value: playerName,
                onChange: (e) => setPlayerName(e.target.value),
                className: 'w-full px-4 py-3 border-2 border-gray-300 rounded-xl focus:border-purple-500 focus:outline-none'
              }),
              h('button', {
                onClick: createRoom,
                disabled: !playerName.trim(),
                className: 'w-full bg-gradient-to-r from-purple-600 to-pink-500 text-white py-3 rounded-xl font-semibold hover:shadow-lg transition disabled:opacity-50'
              }, 'Créer un salon'),
              h('div', { className: 'flex items-center gap-2' },
                h('div', { className: 'flex-1 h-px bg-gray-300' }),
                h('span', { className: 'text-gray-500 text-sm' }, 'OU'),
                h('div', { className: 'flex-1 h-px bg-gray-300' })
              ),
              h('input', {
                type: 'text',
                placeholder: 'Code du salon',
                value: roomCode,
                onChange: (e) => setRoomCode(e.target.value.toUpperCase()),
                className: 'w-full px-4 py-3 border-2 border-gray-300 rounded-xl focus:border-purple-500 focus:outline-none uppercase'
              }),
              h('button', {
                onClick: joinRoom,
                disabled: !playerName.trim() || !roomCode.trim(),
                className: 'w-full bg-gradient-to-r from-orange-500 to-pink-500 text-white py-3 rounded-xl font-semibold hover:shadow-lg transition disabled:opacity-50'
              }, 'Rejoindre')
            )
          )
        );
      }

      if (gameState === 'lobby') {
        return h('div', { className: 'min-h-screen bg-gradient-to-br from-purple-600 via-pink-500 to-orange-400 flex items-center justify-center p-4' },
          h('div', { className: 'bg-white rounded-3xl shadow-2xl p-8 max-w-md w-full' },
            h('div', { className: 'text-center mb-6' },
              h('h2', { className: 'text-2xl font-bold text-gray-800 mb-2' }, 'Salon créé !'),
              h('div', { className: 'flex items-center justify-center gap-2' },
                h('code', { className: 'text-3xl font-mono font-bold text-purple-600' }, currentRoom.code),
                h('button', {
                  onClick: copyRoomCode,
                  className: 'p-2 hover:bg-gray-100 rounded-lg transition'
                }, copied ? '✓' : '📋')
              ),
              h('p', { className: 'text-gray-600 text-sm mt-2' }, 'Partagez ce code avec vos amis')
            ),
            h('div', { className: 'bg-purple-50 rounded-2xl p-6 mb-6' },
              h('h3', { className: 'font-semibold text-gray-800 mb-4 flex items-center gap-2' },
                '👥 Joueurs (' + players.length + ')'
              ),
              h('div', { className: 'space-y-2' },
                players.map((player, idx) =>
                  h('div', { key: idx, className: 'bg-white rounded-lg px-4 py-2 flex items-center justify-between' },
                    h('span', { className: 'font-medium text-gray-800' }, player.name),
                    player.name === currentRoom.host && h('span', { className: 'text-xs bg-purple-100 text-purple-600 px-2 py-1 rounded-full' }, 'Hôte')
                  )
                )
              )
            ),
            h('div', { className: 'space-y-3' },
              isHost && h('button', {
                onClick: startGame,
                disabled: players.length < 2,
                className: 'w-full bg-gradient-to-r from-green-500 to-emerald-500 text-white py-3 rounded-xl font-semibold hover:shadow-lg transition flex items-center justify-center gap-2 disabled:opacity-50'
              }, '▶ Lancer la partie'),
              h('button', {
                onClick: leaveRoom,
                className: 'w-full bg-gray-200 text-gray-700 py-3 rounded-xl font-semibold hover:bg-gray-300 transition'
              }, '← Quitter')
            )
          )
        );
      }

      if (gameState === 'playing') {
        const hasSubmitted = roundWords.some(w => w.player === playerName);
        return h('div', { className: 'min-h-screen bg-gradient-to-br from-blue-600 via-purple-500 to-pink-400 flex items-center justify-center p-4' },
          h('div', { className: 'bg-white rounded-3xl shadow-2xl p-8 max-w-md w-full' },
            h('div', { className: 'text-center mb-8' },
              h('div', { className: 'inline-block bg-purple-100 text-purple-600 px-4 py-2 rounded-full font-semibold mb-4' },
                'Manche ' + roundNumber
              ),
              h('div', { className: 'text-6xl font-bold text-gray-800 mb-4' }, timeLeft + 's')
            ),
            h('div', { className: 'space-y-4' },
              h('div', null,
                h('label', { className: 'block text-sm font-medium text-gray-700 mb-2' }, 'Entrez un mot :'),
                h('input', {
                  type: 'text',
                  value: currentWord,
                  onChange: (e) => setCurrentWord(e.target.value),
                  onKeyPress: (e) => e.key === 'Enter' && submitWord(),
                  disabled: hasSubmitted,
                  className: 'w-full px-4 py-3 border-2 border-gray-300 rounded-xl focus:border-purple-500 focus:outline-none disabled:bg-gray-100',
                  placeholder: 'votre mot...'
                })
              ),
              h('button', {
                onClick: submitWord,
                disabled: !currentWord.trim() || hasSubmitted,
                className: 'w-full bg-gradient-to-r from-purple-600 to-pink-500 text-white py-3 rounded-xl font-semibold hover:shadow-lg transition disabled:opacity-50'
              }, hasSubmitted ? '✓ Mot envoyé' : 'Valider'),
              h('div', { className: 'bg-gray-50 rounded-2xl p-4' },
                h('p', { className: 'text-sm font-medium text-gray-700 mb-2' },
                  'Joueurs ayant soumis : ' + roundWords.length + '/' + players.length
                ),
                h('div', { className: 'flex flex-wrap gap-2' },
                  players.map((player, idx) =>
                    h('span', {
                      key: idx,
                      className: 'px-3 py-1 rounded-full text-sm ' + (roundWords.some(w => w.player === player.name) ? 'bg-green-100 text-green-700' : 'bg-gray-200 text-gray-600')
                    }, player.name)
                  )
                )
              )
            )
          )
        );
      }

      if (gameState === 'results') {
        return h('div', { className: 'min-h-screen bg-gradient-to-br from-red-500 via-orange-500 to-yellow-400 flex items-center justify-center p-4' },
          h('div', { className: 'bg-white rounded-3xl shadow-2xl p-8 max-w-md w-full' },
            h('div', { className: 'text-center mb-6' },
              h('h2', { className: 'text-3xl font-bold text-gray-800 mb-2' }, '❌ Pas encore !'),
              h('p', { className: 'text-gray-600' }, 'Les mots ne correspondent pas...')
            ),
            h('div', { className: 'bg-gray-50 rounded-2xl p-6 mb-6' },
              h('h3', { className: 'font-semibold text-gray-800 mb-4' }, 'Mots proposés :'),
              h('div', { className: 'space-y-2' },
                roundWords.map((w, idx) =>
                  h('div', { key: idx, className: 'bg-white rounded-lg px-4 py-3 flex justify-between items-center' },
                    h('span', { className: 'font-medium text-gray-700' }, w.player),
                    h('span', { className: 'text-lg font-bold text-purple-600' }, w.word)
                  )
                )
              )
            ),
            h('div', { className: 'text-center pulse-anim' },
              h('p', { className: 'text-gray-600' }, 'Prochaine manche dans quelques secondes...')
            )
          )
        );
      }

      if (gameState === 'victory') {
        return h('div', { className: 'min-h-screen bg-gradient-to-br from-green-500 via-emerald-500 to-teal-400 flex items-center justify-center p-4' },
          h('div', { className: 'bg-white rounded-3xl shadow-2xl p-8 max-w-md w-full text-center' },
            h('div', { className: 'mb-6' },
              h('div', { className: 'text-8xl mb-4' }, '🏆'),
              h('h2', { className: 'text-4xl font-bold text-gray-800 mb-2' }, '🎉 Victoire !'),
              h('p', { className: 'text-gray-600' }, 'Vous avez synchronisé vos esprits !')
            ),
            h('div', { className: 'bg-green-50 rounded-2xl p-6 mb-6' },
              h('p', { className: 'text-lg font-semibold text-gray-800 mb-2' }, 'Mot trouvé :'),
              h('p', { className: 'text-3xl font-bold text-green-600' }, roundWords[0] ? roundWords[0].word : ''),
              h('p', { className: 'text-gray-600 mt-4' }, 'En ' + roundNumber + ' manche' + (roundNumber > 1 ? 's' : ''))
            ),
            h('button', {
              onClick: leaveRoom,
              className: 'w-full bg-gradient-to-r from-purple-600 to-pink-500 text-white py-3 rounded-xl font-semibold hover:shadow-lg transition'
            }, 'Retour à l\'accueil')
          )
        );
      }

      return null;
    }

    ReactDOM.render(h(App), document.getElementById('app'));
  </script>
  <script src="https://unpkg.com/@babel/standalone/babel.min.js"></script>
</body>
</html>
