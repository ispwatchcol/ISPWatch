/**
 * «Nombre de usuario» del personal: la parte de antes de la @ (§ 146).
 *
 * La pantalla le pega «@dominio» al final. Si el operador escribía o pegaba el
 * correo completo, el dominio quedaba repetido
 * (juan_perez@mi-isp@mi-isp). Aquí se corta en la primera @,
 * se quitan los espacios y se pasa a minúsculas, igual que lo guarda el servidor.
 */
export const soloUsuario = (value) => String(value ?? '')
  .split('@')[0]
  .replace(/\s+/g, '')
  .toLowerCase()

/** ¿Un usuario de acceso guardado está mal formado (dos @, nada antes de la @)? */
export const loginMalFormado = (login) => {
  const partes = String(login ?? '').split('@')
  return partes.length !== 2 || !partes[0] || !partes[1]
}
