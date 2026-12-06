# GrowthBoost mobile shell — native build wrapper

ANDROID_HOME=${ANDROID_HOME:-$HOME/Library/Android/sdk}
JAVA_HOME=${JAVA_HOME:-/usr/libexec/java_home -v 11 2>/dev/null || echo /usr}

cd "$(dirname "$0")/mobile"

# Install dependencies
echo "📦 Installing Node dependencies..."
npm install

# iOS: install CocoaPods
if [ "$1" = "ios" ]; then
  echo "🍎 Installing CocoaPods..."
  cd ios && pod install && cd ..
fi

echo "✅ Ready. Run: npm start | npm run android | npm run ios"
