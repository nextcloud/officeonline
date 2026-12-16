# SPDX-FileCopyrightText: 2026 Nextcloud GmbH and Nextcloud contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
#
# Microsoft's WOPI validator (https://github.com/microsoft/wopi-validator-core, MIT),
# built from a pinned commit: upstream publishes no image.

FROM mcr.microsoft.com/dotnet/sdk:10.0 AS build
ARG VALIDATOR_REF=b37a6c27af243be5e7c78a3bee3ee605fcc90cb6
WORKDIR /src
RUN git init -q . \
	&& git fetch -q --depth 1 https://github.com/microsoft/wopi-validator-core "$VALIDATOR_REF" \
	&& git checkout -q FETCH_HEAD \
	&& dotnet publish src/WopiValidator/WopiValidator.csproj -f net10.0 -c Release -o /out

FROM mcr.microsoft.com/dotnet/runtime:10.0
WORKDIR /validator
# Without it every run prints "Fontconfig error: No writable cache directories".
ENV XDG_CACHE_HOME=/tmp
COPY --from=build /out .
ENTRYPOINT ["dotnet", "Microsoft.Office.WopiValidator.dll"]
