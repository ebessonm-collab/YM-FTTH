FROM golang:1.24-alpine AS build
WORKDIR /src
COPY go.mod ./
COPY cmd ./cmd
COPY internal ./internal
RUN CGO_ENABLED=0 GOOS=linux go build -o /out/measurement-server ./cmd/server

FROM alpine:3.21
RUN apk add --no-cache wget && adduser -D -H -u 10001 measurement
USER measurement
WORKDIR /app
COPY --from=build /out/measurement-server /app/measurement-server
EXPOSE 8085
ENV MEASUREMENT_HOST=0.0.0.0
ENV MEASUREMENT_PORT=8085
ENTRYPOINT ["/app/measurement-server"]
