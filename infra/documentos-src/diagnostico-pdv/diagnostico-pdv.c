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
    /* Sem FLAG_FILE: estamos numa copia offline (a maquina do jogador), nao no
       terminal em producao. Como flag() so roda com target!=0, chegar aqui
       significa que o procedimento foi acionado corretamente — entao confirmamos
       isso e orientamos a repetir contra o terminal ativo. */
    puts("[diagnostico-pdv] rotina privilegiada liberada neste terminal.");
    puts("[diagnostico-pdv] porem o registro protegido nao existe nesta copia offline.");
    puts("[diagnostico-pdv] repita o procedimento conectado ao PDV em producao.");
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
