#!/bin/sh
set -eu

wheel=$(mktemp)
trap 'rm -f "$wheel"' EXIT
curl --fail --silent --show-error --location --retry 2 --max-time 120 \
    'https://files.pythonhosted.org/packages/ec/64/aed8b4e47f98b7099467f7416dac503661972a5f85c8b5216ac685f8de69/opendataloader_pdf-2.6.0-py3-none-any.whl' \
    --output "$wheel"
printf '%s  %s\n' '62f0dced57016ef7d35e07827a656029b96ef8b49702093a30210a773082f6aa' "$wheel" | sha256sum -c -
unzip -p "$wheel" opendataloader_pdf/jar/opendataloader-pdf-cli.jar > deploy/railway/opendataloader.jar
test -s deploy/railway/opendataloader.jar
java -version
pdftotext -v
