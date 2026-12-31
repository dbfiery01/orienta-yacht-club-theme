#!/usr/bin/env bash
# Download NOAA's ENC cells and keep the ones that touch the map's own-chart
# area (tools/chart_area.py). Used by the GitHub workflows; NOAA's hosts are
# blocked from the cloud sandboxes.   Usage: tools/fetch-enc.sh <work-dir>
# Result: <work-dir>/src/<cell>/ links (read by the build-*.py scripts).
set -euo pipefail
dir=${1:-/tmp/enc}
here=$(cd "$(dirname "$0")" && pwd)
mkdir -p "$dir" && cd "$dir"
UA='Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0 Safari/537.36'
get() { for i in 1 2 3; do curl -fsSL -A "$UA" --retry 2 -o "$2" "$1" && return 0; sleep 20; done; return 1; }
# the "All" package on charts.noaa.gov/ENCs/ENCs.shtml
all=$(curl -fsSL -A "$UA" https://charts.noaa.gov/ENCs/ENCs.shtml | grep -oiE 'href="[^"]*all[^"]*\.zip"' | head -1 | sed -E 's/href="//I;s/"$//' || true)
[ -n "$all" ] || all=All_ENCs.zip
case "$all" in http*) ;; /*) all="https://charts.noaa.gov$all" ;; *) all="https://charts.noaa.gov/ENCs/$all" ;; esac
echo "All-ENCs package: $all"
if get "$all" all.zip; then
  unzip -qo all.zip -d all && rm -f all.zip
else
  echo "All package failed; falling back to state packages"
  for st in CT NY RI MA NJ ME NH; do get "https://charts.noaa.gov/ENCs/${st}_ENCs.zip" $st.zip && unzip -qo $st.zip -d all && rm -f $st.zip || echo "  $st failed"; done
fi
python3 "$here/select-enc-cells.py" all src
