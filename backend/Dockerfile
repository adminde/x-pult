# SPDX-FileCopyrightText: 2026 X-Pult contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# The container of X-Pult: X-Satz with MuseScore, run by AppAPI through HaRP. Every download
# is pinned by commit or checksum, so that the same tag always gives the same PDFs.
#
#   docker build --target test .   the package and its tests, without MuseScore
#   docker build .                 the image AppAPI runs

# Python 3.13 on Debian trixie, as the tag 3.13-slim-trixie pointed to on 2026-12-22.
ARG PYTHON_IMAGE=python:3.13-slim-trixie@sha256:608ead88b4be5e5f73e861b3fc7cc07076c9565a907051140a252e4d7be36534

FROM ${PYTHON_IMAGE} AS xsatz
# X-Satz has no releases yet, so it is taken by commit. The commit also names the fonts.
ARG XSATZ_COMMIT=dc75ab9ac5850255bed85a61ad595e3e911c2cb0
RUN apt-get update && apt-get install -y --no-install-recommends git ca-certificates \
    && rm -rf /var/lib/apt/lists/*
RUN git init /xsatz && cd /xsatz \
    && git fetch --depth 1 https://github.com/adminde/x-satz.git "${XSATZ_COMMIT}" \
    && git checkout --quiet FETCH_HEAD \
    && test "$(git rev-parse HEAD)" = "${XSATZ_COMMIT}"

FROM ${PYTHON_IMAGE} AS downloads
# MuseScore Studio 4.7.6, the version X-Satz is checked with, extracted, so that it runs
# without FUSE.
ARG MUSESCORE_URL=https://github.com/musescore/MuseScore/releases/download/v4.7.6/MuseScore-Studio-4.7.6.261022093-x86_64.AppImage
ARG MUSESCORE_SHA256=5fcbd1f292270eca5c3867d56b767c31a173a155216a415f5caee22553f8e7a6
ADD --checksum=sha256:${MUSESCORE_SHA256} ${MUSESCORE_URL} /musescore.AppImage
RUN chmod +x /musescore.AppImage && cd / && /musescore.AppImage --appimage-extract > /dev/null \
    && mv /squashfs-root /musescore
# The client of HaRP's tunnel, in the version and with the checksum HaRP 0.4.8 uses itself.
ARG FRP_VERSION=0.71.1
ARG FRP_SHA256=1d9875210972a5d1a62b2dc4c48df45ab0af05d3ca1b5e494a014428259df803
ADD --checksum=sha256:${FRP_SHA256} https://github.com/fatedier/frp/releases/download/v${FRP_VERSION}/frp_${FRP_VERSION}_linux_amd64.tar.gz /frp.tar.gz
RUN tar -xzf /frp.tar.gz -C / && mv /frp_${FRP_VERSION}_linux_amd64/frpc /frpc

FROM ${PYTHON_IMAGE} AS app
COPY --from=xsatz /xsatz /tmp/xsatz
COPY pyproject.toml /tmp/backend/
COPY pult_backend /tmp/backend/pult_backend
RUN pip install --no-cache-dir /tmp/xsatz /tmp/backend && rm -rf /tmp/xsatz /tmp/backend

FROM app AS test
RUN pip install --no-cache-dir pytest==9.2.0
COPY tests /tests
CMD ["python", "-m", "pytest", "-q", "/tests"]

FROM app
# What the extracted MuseScore needs beyond what it brings, for rendering without a display.
RUN apt-get update && apt-get install -y --no-install-recommends \
        curl fontconfig libasound2t64 libegl1 libfontconfig1 libfreetype6 libgl1 \
        libglib2.0-0t64 libnss3 libopengl0 libxkbcommon0 \
    && rm -rf /var/lib/apt/lists/*
COPY --from=downloads /musescore /opt/musescore
COPY --from=downloads /frpc /usr/local/bin/frpc
COPY --from=xsatz /xsatz/libs/font/garamond/ /usr/share/fonts/truetype/ebgaramond/
RUN fc-cache -f > /dev/null
# MuseScore 4.7 sets the Qt platform to xcb unless MU_QT_QPA_PLATFORM names another one.
ENV MSCORE=/opt/musescore/AppRun \
    MU_QT_QPA_PLATFORM=offscreen \
    QT_QPA_PLATFORM=offscreen
COPY --chmod=755 start.sh /start.sh
# AppAPI waits for the container to become healthy while it installs the app, so the first
# probe comes after a second.
HEALTHCHECK --interval=30s --timeout=5s --retries=3 --start-period=10s --start-interval=1s \
    CMD curl -sf --unix-socket /tmp/exapp.sock http://localhost/heartbeat || curl -sf "http://127.0.0.1:${APP_PORT}/heartbeat"
ENTRYPOINT ["/start.sh", "python", "-m", "pult_backend.main"]
