# Rebuild: ddev exec bash resources/build/codemirror/build.sh
set -e
W=/tmp/cmbuild; mkdir -p $W; cp /var/www/html/resources/build/codemirror/entry.js $W/
cd $W
[ -f package.json ] || npm init -y >/dev/null
npm i --silent --no-audit --no-fund codemirror@6.0.2 @codemirror/view @codemirror/state @codemirror/commands @codemirror/lang-html @codemirror/lang-css @codemirror/lang-javascript esbuild@0.25.0
OUT=/var/www/html/public/assets/vendor/codemirror; mkdir -p $OUT
npx esbuild entry.js --bundle --minify --format=iife --legal-comments=none --outfile=$OUT/codemirror.js
cp node_modules/codemirror/LICENSE $OUT/LICENSE
node -e 'const p=["codemirror","@codemirror/view","@codemirror/state","@codemirror/lang-html","@codemirror/lang-css","@codemirror/lang-javascript"];console.log(p.map(n=>n+"@"+require("./node_modules/"+n+"/package.json").version).join("\n"))' > $OUT/VERSIONS.txt
ls -l $OUT; cat $OUT/VERSIONS.txt
