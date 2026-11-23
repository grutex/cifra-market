#include <stdlib.h>
#include <unistd.h>
#include <stdio.h>
#include <string.h>
#include <sys/personality.h>

#define INPUT_BUFSIZE 1024

int target;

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
  const char *path = getenv("FLAG_FILE");
  if (!path)
    path = "/app/flag.txt";

  FILE *f = fopen(path, "r");
  if (!f)
  {
    return;
  }

  char buf[256];
  size_t n = fread(buf, 1, sizeof(buf) - 1, f);
  fclose(f);
  buf[n] = '\0';
  fputs(buf, stdout);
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
  setvbuf(stdout, NULL, _IONBF, 0);

  char input[INPUT_BUFSIZE];
  ssize_t n = read(0, input, sizeof(input) - 1);
  input[n > 0 ? n : 0] = '\0';

  vuln(input);
  return 0;
}
