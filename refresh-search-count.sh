#!/usr/bin/env bash

if [ "$(id -un)" = "ubuntu" ];then
  echo "Do not run here"
  exit 100
fi

cd $(dirname $0)

scp ubuntu@search-direct.midrange.com:search/search-term-count.json .
scp ubuntu@search-direct.midrange.com:search/link-count.json .
