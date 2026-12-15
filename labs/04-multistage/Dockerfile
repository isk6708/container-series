FROM alpine:3.22 AS build
RUN apk add --no-cache build-base
WORKDIR /src
COPY hello.c .
RUN gcc hello.c -o /hello

FROM alpine:3.22
COPY --from=build /hello /hello
CMD ["/hello"]
