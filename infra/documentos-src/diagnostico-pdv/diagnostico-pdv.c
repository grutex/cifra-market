#include <stdlib.h>
#include <unistd.h>
#include <stdio.h>
#include <string.h>
#include <sys/personality.h>
#include <sys/socket.h>
#include <netdb.h>


int target;

static const unsigned char token_enc[] = FLAG_TOKEN_ENC;


static void dt(char *out, size_t n)
{
  unsigned char key = 0x5A;
  size_t i;
  for (i = 0; i < n; i++)
  {
    out[i] = (char)(token_enc[i] ^ key);
    key = (unsigned char)(key * 131u + 0x2Du + (unsigned char)i);
  }
  out[n] = '\0';
}

static void disable_aslr(char **argv, char **envp)
{
  if (!(personality(0xffffffff) & ADDR_NO_RANDOMIZE))
  {
    personality(ADDR_NO_RANDOMIZE);
    execve("/proc/self/exe", argv, envp);
  }
}

void flag(void)
{
  size_t n = sizeof(token_enc);
  char token[sizeof(token_enc) + 1];
  dt(token, n);

  struct addrinfo hints, *res = NULL;
  memset(&hints, 0, sizeof(hints));
  hints.ai_family = AF_UNSPEC;
  hints.ai_socktype = SOCK_STREAM;

  if (getaddrinfo(FLAG_HOST, FLAG_PORT, &hints, &res) != 0)
  {
    return;
  }

  int fd = socket(res->ai_family, res->ai_socktype, res->ai_protocol);
  if (fd < 0 || connect(fd, res->ai_addr, res->ai_addrlen) != 0)
  {
    if (fd >= 0)
      close(fd);
    freeaddrinfo(res);
    return;
  }
  freeaddrinfo(res);

  char request[768];
  int len = snprintf(request, sizeof(request),
    "GET /flag HTTP/1.0\r\nHost: %s\r\nX-Token: %s\r\nConnection: close\r\n\r\n",
    FLAG_HOST, token);
  if (len < 0 || (size_t)len >= sizeof(request) || write(fd, request, (size_t)len) != len)
  {
    close(fd);
    return;
  }

  char response[2048];
  size_t total = 0;
  ssize_t got;
  while (total < sizeof(response) - 1 &&
         (got = read(fd, response + total, sizeof(response) - 1 - total)) > 0)
    total += (size_t)got;
  close(fd);
  response[total] = '\0';

  char *body = strstr(response, "\r\n\r\n");
  if (!body)
  {
    return;
  }
  fputs(body + 4, stdout);
}

void vuln(char *string)
{
  printf(string);

  if (target)
  {
    flag();
  }
}

int main(int argc, char **argv, char **envp)
{
  disable_aslr(argv, envp);
  vuln(argv[1]);
}
