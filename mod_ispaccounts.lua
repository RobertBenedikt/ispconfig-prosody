-- Codex 2026-12-12 01:22 CET: private single-host account management for Prosody 13.
local um = require "prosody.core.usermanager"
local json = require "prosody.util.json"
local server = require "prosody.net.server"
local unix = require "socket.unix"
local primary = module.host
-- Codex 2026-12-12 01:55 CET. Restrict management to loaded local virtual hosts.
local path = "/run/isp-prosody/accounts.sock"
local sock, watcher
local function valid(u)
  return type(u)=="string" and #u<=48 and u:match("^[a-z0-9][a-z0-9._%-]*$")
end
local function handle(q)
  if type(q)~="table" then return "invalid" end
  local host=q.host or primary
  if type(host)~="string" or not prosody.hosts[host] or prosody.hosts[host].type~="local" then return "invalid" end
  local a,u,p=q.action,q.user,q.password
  if a=="list" then
    local rows={}
    for name in um.users(host) do
      if valid(name) then
        rows[#rows+1]={name=name,enabled=um.user_is_enabled(name,host),
          online=prosody.hosts[host].sessions[name]~=nil}
      end
    end
    table.sort(rows,function(x,y) return x.name<y.name end)
    return {host=host,users=rows}
  end
  if not valid(u) then return "invalid" end
  if a=="create" or a=="password" then
    if type(p)~="string" or #p<16 or #p>128 or p:find("[^!-~]") then return "password" end
  end
  local ok
  if a=="create" then
    for name in um.users(host) do if name==u then return "exists" end end
    ok=um.create_user(u,p,host)
  elseif not um.user_exists(u,host) then return "missing"
  elseif a=="password" then ok=um.set_password(u,p,host)
  elseif a=="disable" then ok=um.disable_user(u,host,{reason="Administrator"})
  elseif a=="enable" then ok=um.enable_user(u,host)
  elseif a=="delete" and q.confirm==u.."@"..host and um.user_is_enabled(u,host)==false then
    ok=um.delete_user(u,host)
  else return "invalid" end
  return ok and "ok" or "failed"
end
local function accept()
  local client=sock:accept()
  if not client then return end
  client:settimeout(0)
  local reader,buf=nil,""
  local function finish()
    if reader then reader:close(); reader=nil; client:close() end
  end
  reader=server.watchfd(client:getfd(),function()
    local data,err,partial=client:receive(2049-#buf)
    buf=buf..(data or partial or "")
    if #buf>2048 then finish(); return end
    if not buf:find("\n",1,true) then
      if err~="timeout" then finish() end
      return
    end
    local success,result=pcall(function() return handle(json.decode(buf)) end)
    client:send(json.encode(success and result or "failed").."\n")
    finish()
  end)
  module:add_timer(5,finish)
end
function module.load()
  sock=unix.stream()
  sock:settimeout(0)
  os.remove(path)
  assert(sock:bind(path))
  assert(sock:listen(8))
  watcher=assert(server.watchfd(sock:getfd(),accept))
end
function module.unload()
  if watcher then watcher:close() end
  if sock then sock:close() end
  os.remove(path)
end
