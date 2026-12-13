FROM php:8.4.28-cli-bookworm@sha256:93a0fed307238c5645ccff9d4b87625bd5b96fdfa987e243dab531fd6140bac8
RUN apt-get update && apt-get install -y --no-install-recommends git python3 openssl ca-certificates coreutils util-linux \
    && rm -rf /var/lib/apt/lists/*
COPY docker/git-spike/ /opt/git-spike/
COPY docker/git-reader/ /opt/git-reader/
COPY docker/host-storage/quota_broker.py /opt/git-spike/quota_broker.py
RUN chmod 755 /opt/git-spike/hooks/pre-receive /opt/git-spike/askpass.py
ENV PYTHONDONTWRITEBYTECODE=1
WORKDIR /work
USER 10001:10001
CMD ["python3", "/opt/git-spike/server.py"]
